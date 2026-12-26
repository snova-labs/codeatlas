import { Dependencies, Group, Hierarchy, Methods, Row } from '../primitives';
import { shortType } from '../../../lib/php-types';
import { isModelSourceDeclared } from '../../../types/analysis';
import type { RepositoryMetadata } from '../../../types/analysis';

/**
 * Typed detail view for a repository node.
 *
 * Nothing in PHP declares which model a repository is for, so the analyzer
 * infers it four ways and records which one it used. The view keeps that
 * provenance visible rather than presenting a guess as a fact: a model read
 * off a constructor signature is a fact about the code, one taken from a
 * return type is a reading of it.
 */
export function RepositoryView({ meta }: { meta: RepositoryMetadata }): React.JSX.Element {
  const declared = meta.model_source !== null && isModelSourceDeclared(meta.model_source);

  return (
    <>
      <Row label="FQCN" value={meta.fqcn} />
      {meta.interface !== null && <Row label="Bound to" value={shortType(meta.interface)} />}

      {meta.model === null ? (
        <Row label="Model" value="none detected" />
      ) : (
        <>
          <Row label="Model" value={shortType(meta.model)} />
          <div className="flex justify-between gap-3 py-1 text-sm">
            <span className="shrink-0 text-atlas-text-muted">Model source</span>
            <span
              className={`truncate text-right font-mono ${
                declared ? 'text-atlas-success' : 'text-atlas-warning'
              }`}
              title={
                declared
                  ? 'Declared in the code — read directly from the class.'
                  : 'Inferred from usage — the class never names its model outright.'
              }
            >
              {meta.model_source?.replaceAll('_', ' ')}
              {declared ? '' : ' (inferred)'}
            </span>
          </div>
        </>
      )}

      <Hierarchy parent={meta.parent} interfaces={meta.interfaces} traits={meta.traits} />
      {meta.abstract && <Row label="Kind" value="Abstract" />}

      {meta.query_methods.length > 0 && (
        <Group title={`Query methods (${String(meta.query_methods.length)})`}>
          <Row label="Reads or writes" value={meta.query_methods.join(', ')} />
        </Group>
      )}

      <Dependencies dependencies={meta.dependencies} />
      <Methods methods={meta.methods} />
    </>
  );
}
