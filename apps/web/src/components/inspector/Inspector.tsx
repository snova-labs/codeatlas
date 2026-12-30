import { useMemo } from 'react';

import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { nodeColor } from '../../lib/node-colors';
import { synthesizeNode } from '../../lib/graph-layout';
import { Row } from './primitives';
import { ControllerView } from './views/ControllerView';
import { MiddlewareView } from './views/MiddlewareView';
import { EventView } from './views/EventView';
import { GateView } from './views/GateView';
import { JobView } from './views/JobView';
import { ListenerView } from './views/ListenerView';
import { ModelView } from './views/ModelView';
import { PolicyView } from './views/PolicyView';
import { RepositoryView } from './views/RepositoryView';
import { RouteView } from './views/RouteView';
import { ServiceView } from './views/ServiceView';
import {
  isControllerMetadata,
  isMiddlewareMetadata,
  isEventMetadata,
  isGateMetadata,
  isJobMetadata,
  isPolicyMetadata,
  isListenerMetadata,
  isModelMetadata,
  isRepositoryMetadata,
  isRouteMetadata,
  isServiceMetadata,
} from '../../types/analysis';
import type { AnalysisNode } from '../../types/analysis';

/**
 * Pick the typed view for a node.
 *
 * Dispatch is on node.type, not on metadata shape: services, repositories
 * and controllers all carry an `fqcn` with `methods` and `dependencies`, so
 * shape alone cannot tell them apart. The guard that follows is a validity
 * check on the metadata, not the discriminator — a node whose metadata does
 * not match its type falls through to the generic view rather than throwing.
 */
function TypedView({ node }: { node: AnalysisNode }): React.JSX.Element {
  const meta = node.metadata;

  switch (node.type) {
    case 'route':
      if (isRouteMetadata(meta)) {
        return <RouteView meta={meta} />;
      }
      break;
    case 'controller':
      if (isControllerMetadata(meta)) {
        return <ControllerView meta={meta} />;
      }
      break;
    case 'middleware':
      if (isMiddlewareMetadata(meta)) {
        return <MiddlewareView meta={meta} />;
      }
      break;
    case 'service':
      if (isServiceMetadata(meta)) {
        return <ServiceView meta={meta} />;
      }
      break;
    case 'repository':
      if (isRepositoryMetadata(meta)) {
        return <RepositoryView meta={meta} />;
      }
      break;
    case 'model':
      if (isModelMetadata(meta)) {
        return <ModelView meta={meta} />;
      }
      break;
    case 'event':
      if (isEventMetadata(meta)) {
        return <EventView meta={meta} />;
      }
      break;
    case 'listener':
      if (isListenerMetadata(meta)) {
        return <ListenerView meta={meta} />;
      }
      break;
    case 'policy':
      if (isPolicyMetadata(meta)) {
        return <PolicyView meta={meta} />;
      }
      break;

    case 'gate':
      if (isGateMetadata(meta)) {
        return <GateView meta={meta} />;
      }
      break;

    case 'job':
      if (isJobMetadata(meta)) {
        return <JobView meta={meta} />;
      }
      break;
    default:
      break;
  }

  return (
    <>
      {Object.entries(meta)
        .filter(([, v]) => typeof v === 'string' || typeof v === 'number')
        .map(([key, value]) => (
          <Row key={key} label={key} value={String(value)} />
        ))}
    </>
  );
}

/**
 * Right panel: properties of the selected node.
 * Each analyzed node type gets a dedicated, typed detail view; anything
 * else — including the placeholders synthesized for edge endpoints whose
 * analyzer does not exist yet — falls back to generic metadata rows.
 */
export function Inspector(): React.JSX.Element {
  const document = useAnalysisStore((s) => s.document);
  const selectedNodeId = useGraphStore((s) => s.selectedNodeId);

  const node: AnalysisNode | null = useMemo(() => {
    if (document === null || selectedNodeId === null) {
      return null;
    }

    return (
      document.graph.nodes.find((n) => n.id === selectedNodeId) ?? synthesizeNode(selectedNodeId)
    );
  }, [document, selectedNodeId]);

  const connections = useMemo(() => {
    if (document === null || node === null) {
      return { outgoing: [], incoming: [] };
    }

    return {
      outgoing: document.graph.edges.filter((e) => e.source === node.id),
      incoming: document.graph.edges.filter((e) => e.target === node.id),
    };
  }, [document, node]);

  if (node === null) {
    return (
      <aside
        aria-label="Inspector"
        className="w-80 min-w-80 border-l border-atlas-border bg-atlas-bg-secondary p-4"
      >
        <p className="text-sm text-atlas-text-muted">Select a node to inspect it.</p>
      </aside>
    );
  }

  return (
    <aside
      aria-label="Inspector"
      className="flex w-80 min-w-80 flex-col overflow-y-auto border-l border-atlas-border bg-atlas-bg-secondary"
    >
      <header className="border-b border-atlas-border p-4">
        <div className="flex items-center gap-2">
          <span
            aria-hidden
            className="inline-block h-2.5 w-2.5 rounded-full"
            style={{ backgroundColor: nodeColor(node.type) }}
          />
          <h2 className="truncate text-base font-semibold text-atlas-text-primary">{node.label}</h2>
        </div>
        <p className="mt-0.5 text-xs capitalize text-atlas-text-secondary">
          {node.type.replaceAll('_', ' ')}
        </p>
      </header>

      <section aria-label="Properties" className="border-b border-atlas-border p-4">
        <h3 className="mb-2 text-xs font-semibold uppercase tracking-wide text-atlas-text-muted">
          Properties
        </h3>

        <TypedView node={node} />

        {node.file !== null && <Row label="File" value={node.file.path} />}
      </section>

      {(connections.outgoing.length > 0 || connections.incoming.length > 0) && (
        <section aria-label="Connections" className="p-4">
          <h3 className="mb-2 text-xs font-semibold uppercase tracking-wide text-atlas-text-muted">
            Connections
          </h3>
          {connections.outgoing.map((edge) => (
            <div key={edge.id} className="truncate py-0.5 text-sm text-atlas-text-secondary">
              <span aria-hidden>→ </span>
              {edge.target}
            </div>
          ))}
          {connections.incoming.map((edge) => (
            <div key={edge.id} className="truncate py-0.5 text-sm text-atlas-text-secondary">
              <span aria-hidden>← </span>
              {edge.source}
            </div>
          ))}
        </section>
      )}
    </aside>
  );
}
