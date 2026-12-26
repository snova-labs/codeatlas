import { Dependencies, Hierarchy, Methods, Row } from '../primitives';
import type { ControllerMetadata } from '../../../types/analysis';

/** Typed detail view for a controller node. */
export function ControllerView({ meta }: { meta: ControllerMetadata }): React.JSX.Element {
  return (
    <>
      <Row label="FQCN" value={meta.fqcn} />
      <Hierarchy parent={meta.parent} interfaces={meta.interfaces} traits={meta.traits} />
      {meta.invokable && <Row label="Kind" value="Invokable" />}
      {meta.abstract && <Row label="Kind" value="Abstract" />}

      <Dependencies dependencies={meta.dependencies} />
      <Methods methods={meta.methods} />
    </>
  );
}
