import { useEffect, useMemo } from 'react';
import { Background, Controls, MiniMap, ReactFlow, useReactFlow } from '@xyflow/react';
import type { NodeMouseHandler } from '@xyflow/react';

import '@xyflow/react/dist/style.css';

import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { useUiStore } from '../../stores/uiStore';
import { dependencyChain } from '../../lib/dependency-chain';
import { highlightChain, layoutGraph } from '../../lib/graph-layout';
import { nodeColor } from '../../lib/node-colors';
import { AtlasNode } from './nodes/AtlasNode';
import type { AtlasFlowNode } from './nodes/AtlasNode';

const nodeTypes = { atlas: AtlasNode };

/**
 * Center panel: the architecture graph (React Flow).
 * Selecting a node in the sidebar centers the viewport on it.
 */
export function GraphCanvas(): React.JSX.Element {
  const document = useAnalysisStore((s) => s.document);
  const selectedNodeId = useGraphStore((s) => s.selectedNodeId);
  const selectNode = useGraphStore((s) => s.selectNode);
  const chainHighlight = useUiStore((s) => s.chainHighlight);
  const { fitView, setCenter, getNode } = useReactFlow();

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

    // With a chain highlighted, frame the whole chain rather than the one
    // node: centering on the selection pushes the path that was just
    // highlighted off the edges of the canvas.
    if (chainNodeIds.length > 1) {
      void fitView({ nodes: chainNodeIds, padding: 0.2, duration: 300, maxZoom: 1.2 });

      return;
    }

    const node = getNode(selectedNodeId);
    if (node !== undefined) {
      void setCenter(node.position.x + 140, node.position.y + 30, { zoom: 1.2, duration: 300 });
    }
  }, [selectedNodeId, chainNodeIds, getNode, setCenter, fitView]);

  useEffect(() => {
    if (flowNodes.length > 0) {
      void fitView({ padding: 0.15 });
    }
  }, [flowNodes.length, fitView]);

  const onNodeClick: NodeMouseHandler<AtlasFlowNode> = (_event, node) => {
    selectNode(node.id);
  };

  return (
    <div className="h-full flex-1 bg-atlas-bg-primary" data-testid="graph-canvas">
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
        fitView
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
