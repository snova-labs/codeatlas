import { Row } from '../primitives';
import type { RouteMetadata } from '../../../types/analysis';

/** Typed detail view for a route node. */
export function RouteView({ meta }: { meta: RouteMetadata }): React.JSX.Element {
  return (
    <>
      <Row label="URI" value={meta.uri} />
      <Row label="Methods" value={meta.methods.join(', ')} />
      {meta.name !== null && <Row label="Name" value={meta.name} />}
      {meta.controller !== null && <Row label="Controller" value={meta.controller} />}
      {meta.action !== null && <Row label="Action" value={meta.action} />}
      {meta.is_closure && <Row label="Handler" value="Closure" />}
      {meta.middleware.length > 0 && <Row label="Middleware" value={meta.middleware.join(', ')} />}
      {meta.parameters.length > 0 && <Row label="Parameters" value={meta.parameters.join(', ')} />}
      {Object.keys(meta.where).length > 0 && (
        <Row
          label="Constraints"
          value={Object.entries(meta.where)
            .map(([k, v]) => `${k}: ${v}`)
            .join(', ')}
        />
      )}
    </>
  );
}
