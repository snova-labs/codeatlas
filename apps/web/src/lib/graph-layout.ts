import { layerSizes, layeredPlacement } from './layered-layout';
import type { AnalysisEdge, AnalysisNode, NodeType } from '../types/analysis';
import type { AtlasFlowNode } from '../components/graph/nodes/AtlasNode';
import type { DependencyChain } from './dependency-chain';
import type { Edge as FlowEdge } from '@xyflow/react';

/**
 * Column pitch and row pitch. Both are node size plus a gutter: the gutter
 * between columns carries the edge labels ("2 relationships"), the one
 * between rows keeps parallel edges apart.
 */
const COLUMN_WIDTH = 320;
const ROW_HEIGHT = 92;

/**
 * Explicit node dimensions.
 *
 * React Flow's MiniMap draws a rect per node from the node's declared or
 * measured size, and skips any node it has no size for. AtlasNode sizes
 * itself from its content (min-w/max-w), so without these the minimap
 * renders its mask over an empty SVG — which reads as a blank grey panel
 * rather than as a map. Declaring the size also makes the layout
 * deterministic instead of content-dependent.
 */
export const NODE_WIDTH = 240;
export const NODE_HEIGHT = 56;

const KNOWN_TYPES = new Set<string>([
  'route',
  'controller',
  'controller_method',
  'interface',
  'trait',
  'middleware',
  'middleware_group',
  'service',
  'repository',
  'model',
  'model_relationship',
  'event',
  'listener',
  'job',
  'notification',
  'policy',
  'policy_method',
  'command',
  'schedule_entry',
  'migration',
  'factory',
  'seeder',
  'provider',
  'config',
  'view',
]);

/**
 * Derive a placeholder node from an edge endpoint that no analyzer has
 * produced yet. Node IDs follow the {type}::{qualifier} convention
 * (JSON_SCHEMA.md), so the type and a display label are recoverable.
 *
 * Example: with only the routes analyzer installed, controllers exist
 * solely as edge targets — the graph still shows what routes point at.
 */
export function synthesizeNode(id: string): AnalysisNode | null {
  const separator = id.indexOf('::');

  if (separator === -1) {
    return null;
  }

  const type = id.slice(0, separator);
  const qualifier = id.slice(separator + 2);

  if (!KNOWN_TYPES.has(type)) {
    return null;
  }

  const shortLabel = qualifier.includes('\\')
    ? (qualifier.split('\\').pop() ?? qualifier)
    : qualifier;

  return {
    id,
    type: type as NodeType,
    label: shortLabel,
    group: null,
    file: null,
    metadata: { synthesized: true, qualifier },
    tags: ['synthesized'],
  };
}

/**
 * Lay the graph out left→right by dependency depth.
 *
 * Columns come from the graph's own structure (see layered-layout.ts), not
 * from a fixed list of node types, so the canvas reflects the code being
 * mapped rather than the number of analyzers installed. Layers are centred
 * against one another vertically, which keeps the trunk of the graph on one
 * line instead of hanging every layer from the top edge.
 *
 * Edge endpoints without a real node still get a synthesized placeholder,
 * so relationships render before their analyzer exists.
 */
export function layoutGraph(
  nodes: AnalysisNode[],
  edges: AnalysisEdge[],
): { flowNodes: AtlasFlowNode[]; flowEdges: FlowEdge[] } {
  const allNodes = [...nodes];
  const present = new Set(nodes.map((n) => n.id));

  for (const edge of edges) {
    for (const endpoint of [edge.source, edge.target]) {
      if (!present.has(endpoint)) {
        const ghost = synthesizeNode(endpoint);
        if (ghost !== null) {
          allNodes.push(ghost);
          present.add(endpoint);
        }
      }
    }
  }

  const placement = layeredPlacement(allNodes, edges);
  const sizes = layerSizes(placement);
  const tallest = Math.max(1, ...sizes.values());

  const flowNodes: AtlasFlowNode[] = allNodes.map((node) => {
    const { layer, order } = placement.get(node.id) ?? { layer: 0, order: 0 };
    const inLayer = sizes.get(layer) ?? 1;

    // Centre each layer against the tallest one, so a layer holding a single
    // controller lines up with the middle of the five models it reaches
    // rather than with their first row.
    const offset = (tallest - inLayer) / 2;

    return {
      id: node.id,
      type: 'atlas',
      position: { x: layer * COLUMN_WIDTH, y: Math.round((order + offset) * ROW_HEIGHT) },
      width: NODE_WIDTH,
      height: NODE_HEIGHT,
      data: { analysis: node },
    };
  });

  const flowEdges: FlowEdge[] = edges
    .filter((e) => present.has(e.source) && present.has(e.target))
    .map((edge) => ({
      id: edge.id,
      source: edge.source,
      target: edge.target,
      label: edge.label ?? undefined,
      type: 'smoothstep',
    }));

  return { flowNodes, flowEdges };
}

/** Stroke width and color applied to an edge on the highlighted chain. */
const CHAIN_EDGE_STYLE = { stroke: 'var(--atlas-accent)', strokeWidth: 2 } as const;
const DIMMED_EDGE_STYLE = { opacity: 0.15 } as const;

/**
 * Fade everything that is not on the given dependency chain.
 *
 * Returns the input untouched when highlighting is off or the chain is
 * empty, so an unselected graph renders exactly as it did before. Kept
 * separate from layoutGraph because layout is expensive and depends only on
 * the document, while highlighting changes on every selection.
 */
export function highlightChain(
  flowNodes: AtlasFlowNode[],
  flowEdges: FlowEdge[],
  chain: DependencyChain,
  enabled = true,
): { flowNodes: AtlasFlowNode[]; flowEdges: FlowEdge[] } {
  if (!enabled || chain.nodeIds.size === 0) {
    return { flowNodes, flowEdges };
  }

  return {
    flowNodes: flowNodes.map((node) => ({
      ...node,
      data: { ...node.data, dimmed: !chain.nodeIds.has(node.id) },
    })),
    flowEdges: flowEdges.map((edge) => {
      const onChain = chain.edgeIds.has(edge.id);

      return {
        ...edge,
        animated: onChain,
        style: onChain ? CHAIN_EDGE_STYLE : DIMMED_EDGE_STYLE,
      };
    }),
  };
}
