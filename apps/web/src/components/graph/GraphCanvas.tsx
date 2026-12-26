import { useEffect, useMemo, useRef } from 'react';
import { Background, Controls, MiniMap, ReactFlow, useReactFlow } from '@xyflow/react';
import type { NodeMouseHandler } from '@xyflow/react';

import '@xyflow/react/dist/style.css';

import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { useUiStore } from '../../stores/uiStore';
import { dependencyChain } from '../../lib/dependency-chain';
import { NODE_HEIGHT, NODE_WIDTH, highlightChain, layoutGraph } from '../../lib/graph-layout';
import { nodeColor } from '../../lib/node-colors';
import { boundsOf, fitZoom, initialViewport } from '../../lib/viewport';
import { AtlasNode } from './nodes/AtlasNode';
import type { AtlasFlowNode } from './nodes/AtlasNode';

const nodeTypes = { atlas: AtlasNode };

/**
 * The zoom below which the app will not place itself.
 *
 * Fitting a whole architecture into the canvas sounds right and reads
 * badly: the demo graph is 2160px of layout in a ~1040px pane, so
 * fit-to-view lands at 0.42 and renders 14px labels at six pixels. No
 * layout fixes that — seven layers of 240px nodes cannot be both complete
 * and legible in half the width — so the app stops zooming out at a size
 * that can still be read and lets the view overflow.
 *
 * Nothing is lost by it: the Controls' fit button still frames everything
 * on demand, the minimap shows where you are, and the sidebar lists every
 * node. The default is now readable rather than merely complete.
 */
const READABLE_ZOOM = 0.75;

/**
 * Center panel: the architecture graph (React Flow).
 * Selecting a node in the sidebar frames it and its dependency chain.
 */
export function GraphCanvas(): React.JSX.Element {
  const document = useAnalysisStore((s) => s.document);
  const selectedNodeId = useGraphStore((s) => s.selectedNodeId);
  const selectNode = useGraphStore((s) => s.selectNode);
  const chainHighlight = useUiStore((s) => s.chainHighlight);
  const { fitView, setCenter, setViewport, getNode } = useReactFlow();
  const containerRef = useRef<HTMLDivElement>(null);

  // Layout depends only on the document, so it is not recomputed on selection.
  const laidOut = useMemo(() => {
    if (document === null) {
      return { flowNodes: [], flowEdges: [] };
    }

    return layoutGraph(document.graph.nodes, document.graph.edges);
  }, [document]);

  const { flowNodes, flowEdges } = useMemo(() => {
    const chain = dependencyChain(document?.graph.edges ?? [], selectedNodeId);

    return highlightChain(laidOut.flowNodes, laidOut.flowEdges, chain, chainHighlight);
  }, [document, laidOut, selectedNodeId, chainHighlight]);

  const nodesWithSelection = useMemo(
    () =>
      flowNodes.map((n) => ({
        ...n,
        selected: n.id === selectedNodeId,
      })),
    [flowNodes, selectedNodeId],
  );

  const chainNodeIds = useMemo(
    () => flowNodes.filter((n) => n.data.dimmed === false).map((n) => ({ id: n.id })),
    [flowNodes],
  );

  useEffect(() => {
    if (selectedNodeId === null) {
      return;
    }

    const node = getNode(selectedNodeId);
    const centreOnSelection = (zoom: number): void => {
      if (node !== undefined) {
        void setCenter(node.position.x + NODE_WIDTH / 2, node.position.y + NODE_HEIGHT / 2, {
          zoom,
          duration: 300,
        });
      }
    };

    // With a chain highlighted, frame the whole chain rather than the one
    // node: centring on the selection pushes the path that was just
    // highlighted off the edges of the canvas.
    //
    // Unless the chain is too wide to frame legibly. Then fitView would
    // centre its bounding box and clip both ends — and for a selection at
    // either end, such as a route, that puts the node the user just
    // clicked off-screen. Measured: 290px past the left edge. So fall back
    // to centring the selection and showing as much chain as fits round it.
    if (chainNodeIds.length > 1) {
      const pane = containerRef.current?.getBoundingClientRect();
      const onChain = new Set(chainNodeIds.map((n) => n.id));
      const chainNodes = laidOut.flowNodes.filter((n) => onChain.has(n.id));
      const framed =
        pane === undefined
          ? 1
          : fitZoom(boundsOf(chainNodes), { width: pane.width, height: pane.height }, 0.2);

      if (framed >= READABLE_ZOOM) {
        void fitView({ nodes: chainNodeIds, padding: 0.2, duration: 300, maxZoom: 1.2 });
      } else {
        centreOnSelection(READABLE_ZOOM);
      }

      return;
    }

    centreOnSelection(1.2);
  }, [selectedNodeId, chainNodeIds, laidOut, getNode, setCenter, fitView]);

  // Opening view, computed rather than fitted: fit when that is legible,
  // otherwise clamp to a readable zoom and show the leading edge.
  //
  // ReactFlow's own `fitView` prop is deliberately not set. It runs after
  // this effect and would silently win, putting the graph back to 0.44 and
  // six-pixel labels — which is exactly the bug this replaced, and an
  // invisible one, since the code here would still look right.
  useEffect(() => {
    if (laidOut.flowNodes.length === 0) {
      return;
    }

    const pane = containerRef.current?.getBoundingClientRect();

    if (pane === undefined || pane.width === 0) {
      void fitView({ padding: 0.15, minZoom: READABLE_ZOOM });

      return;
    }

    void setViewport(
      initialViewport(
        boundsOf(laidOut.flowNodes),
        { width: pane.width, height: pane.height },
        {
          minZoom: READABLE_ZOOM,
        },
      ),
    );
    // Keyed on the laid-out graph, never on the highlighted copy.
    // Highlighting rebuilds every node object on each selection, so
    // depending on those would re-run this and snap the view back to the
    // opening position the instant the user selected anything.
  }, [laidOut, fitView, setViewport]);

  const onNodeClick: NodeMouseHandler<AtlasFlowNode> = (_event, node) => {
    selectNode(node.id);
  };

  return (
    <div
      className="h-full flex-1 bg-atlas-bg-primary"
      data-testid="graph-canvas"
      ref={containerRef}
    >
      <ReactFlow
        nodes={nodesWithSelection}
        edges={flowEdges}
        nodeTypes={nodeTypes}
        onNodeClick={onNodeClick}
        onPaneClick={() => {
          selectNode(null);
        }}
        proOptions={{ hideAttribution: true }}
        minZoom={0.2}
      >
        <Background gap={24} />
        <Controls showInteractive={false} />
        <MiniMap
          pannable
          zoomable
          className="!bg-atlas-bg-secondary"
          // Without these the minimap renders as a flat grey block: the
          // default mask is opaque light grey and nodes draw in the same
          // grey, so nothing in it is readable on the dark theme.
          maskColor="rgba(15, 17, 23, 0.6)"
          nodeColor={(n) => nodeColor((n as AtlasFlowNode).data.analysis.type)}
          nodeStrokeWidth={0}
        />
      </ReactFlow>
    </div>
  );
}
