import { Row } from '../primitives';
import type { MiddlewareMetadata } from '../../../types/analysis';

/** Typed detail view for a middleware node. */
export function MiddlewareView({ meta }: { meta: MiddlewareMetadata }): React.JSX.Element {
  return (
    <>
      {meta.alias !== null && <Row label="Alias" value={meta.alias} />}
      {meta.fqcn !== null && <Row label="FQCN" value={meta.fqcn} />}
      {meta.parameters.length > 0 && (
        <Row label="Parameters" value={meta.parameters.map((p) => `$${p}`).join(', ')} />
      )}
      {meta.groups.length > 0 && <Row label="Groups" value={meta.groups.join(', ')} />}
      {meta.priority !== null && <Row label="Priority" value={String(meta.priority)} />}
      <Row label="Global" value={meta.global ? 'yes' : 'no'} />
      {meta.framework && (
        <Row label="Source" value="Laravel built-in — not registered by this app" />
      )}
    </>
  );
}
