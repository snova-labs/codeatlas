import { Dependencies, Hierarchy, Methods, Row } from '../primitives';
import { shortType } from '../../../lib/php-types';
import type { ServiceMetadata } from '../../../types/analysis';

/**
 * Typed detail view for a service node.
 *
 * What distinguishes a service from a plain class is the container: if a
 * provider binds it to an interface, callers depend on the interface and the
 * concrete class is swappable. That binding is the first thing shown.
 */
export function ServiceView({ meta }: { meta: ServiceMetadata }): React.JSX.Element {
  return (
    <>
      <Row label="FQCN" value={meta.fqcn} />
      {meta.interface !== null && <Row label="Bound to" value={shortType(meta.interface)} />}
      <Hierarchy parent={meta.parent} interfaces={meta.interfaces} traits={meta.traits} />
      {meta.abstract && <Row label="Kind" value="Abstract" />}

      <Dependencies dependencies={meta.dependencies} />
      <Methods methods={meta.methods} />
    </>
  );
}
