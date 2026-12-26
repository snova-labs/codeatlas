import { Dependencies, Group, Hierarchy, Methods, Row } from '../primitives';
import { shortType } from '../../../lib/php-types';
import { isMassAssignable } from '../../../types/analysis';
import type { ModelMetadata, ModelRelationship } from '../../../types/analysis';

/**
 * Typed detail view for a model node.
 *
 * Two things here are readings rather than facts, and the view says which.
 * A table name taken from `protected $table` was read; one derived from the
 * class name reproduces what Laravel's inflector would compute at runtime,
 * which CodeAtlas cannot call without executing the application.
 *
 * Mass assignment is the other: `$guarded = []` with no `$fillable` turns
 * protection off entirely, and that is worth showing plainly rather than
 * leaving a reader to infer it from two empty lists.
 */
export function ModelView({ meta }: { meta: ModelMetadata }): React.JSX.Element {
  const derived = meta.table_source === 'convention';
  const castEntries = Object.entries(meta.casts);
  const eventEntries = Object.entries(meta.events);

  return (
    <>
      <Row label="FQCN" value={meta.fqcn} />

      <div className="flex justify-between gap-3 py-1 text-sm">
        <span className="shrink-0 text-atlas-text-muted">Table</span>
        <span
          className={`truncate text-right font-mono ${
            derived ? 'text-atlas-warning' : 'text-atlas-text'
          }`}
          title={
            derived
              ? 'Derived from the class name by Laravel’s naming convention — not declared in the model.'
              : 'Declared outright in the model.'
          }
        >
          {meta.table}
          {derived ? ' (inferred)' : ''}
        </span>
      </div>

      <Hierarchy parent={meta.parent} interfaces={meta.interfaces} traits={meta.traits} />
      {meta.abstract && <Row label="Kind" value="Abstract" />}
      {meta.factory !== null && <Row label="Factory" value={shortType(meta.factory)} />}

      {meta.relationships.length > 0 && (
        <Group title={`Relationships (${String(meta.relationships.length)})`}>
          {meta.relationships.map((relationship) => (
            <RelationshipRow key={relationship.id} relationship={relationship} />
          ))}
        </Group>
      )}

      {meta.scopes.length > 0 && (
        <Group title={`Scopes (${String(meta.scopes.length)})`}>
          <Row label="Local scopes" value={meta.scopes.join(', ')} />
        </Group>
      )}

      {castEntries.length > 0 && (
        <Group title={`Casts (${String(castEntries.length)})`}>
          {castEntries.map(([attribute, cast]) => (
            <Row key={attribute} label={attribute} value={cast} />
          ))}
        </Group>
      )}

      <Group title="Mass assignment">
        {isMassAssignable(meta) ? (
          <div className="flex justify-between gap-3 py-1 text-sm">
            <span className="shrink-0 text-atlas-text-muted">Protection</span>
            <span
              className="truncate text-right font-mono text-atlas-warning"
              title="$guarded is declared empty and nothing narrows it, so any attribute can be mass-assigned."
            >
              off ($guarded = [])
            </span>
          </div>
        ) : (
          <>
            {meta.fillable !== null && (
              <Row
                label="Fillable"
                value={meta.fillable.length > 0 ? meta.fillable.join(', ') : 'none'}
              />
            )}
            {meta.guarded !== null && meta.guarded.length > 0 && (
              <Row label="Guarded" value={meta.guarded.join(', ')} />
            )}
            {meta.fillable === null && meta.guarded === null && (
              <Row label="Declared" value="neither $fillable nor $guarded" />
            )}
          </>
        )}
        {meta.hidden.length > 0 && <Row label="Hidden" value={meta.hidden.join(', ')} />}
        {meta.appends.length > 0 && <Row label="Appends" value={meta.appends.join(', ')} />}
      </Group>

      {eventEntries.length > 0 && (
        <Group title={`Events (${String(eventEntries.length)})`}>
          {eventEntries.map(([event, eventClass]) => (
            <Row key={event} label={event} value={shortType(eventClass)} />
          ))}
        </Group>
      )}

      {meta.observers.length > 0 && (
        <Group title={`Observers (${String(meta.observers.length)})`}>
          {meta.observers.map((observer) => (
            <Row key={observer} label="Observed by" value={shortType(observer)} />
          ))}
        </Group>
      )}

      <Dependencies dependencies={[]} />
      <Methods methods={meta.methods} />
    </>
  );
}

/**
 * One relationship. `morphTo` names no related class — its target is decided
 * at runtime by a stored type column — so it shows what it is rather than an
 * invented target.
 */
function RelationshipRow({
  relationship,
}: {
  relationship: ModelRelationship;
}): React.JSX.Element {
  const target =
    relationship.related_model === null
      ? 'polymorphic (runtime)'
      : shortType(relationship.related_model);

  const detail = [
    relationship.foreign_key !== null ? `fk: ${relationship.foreign_key}` : null,
    relationship.local_key !== null ? `local: ${relationship.local_key}` : null,
    relationship.pivot_table !== null ? `pivot: ${relationship.pivot_table}` : null,
    relationship.through_model !== null
      ? `through: ${shortType(relationship.through_model)}`
      : null,
  ].filter((part): part is string => part !== null);

  return (
    <div className="py-1 text-sm">
      <div className="flex justify-between gap-3">
        <span className="shrink-0 font-mono text-atlas-text">{relationship.name}</span>
        <span
          className={`truncate text-right font-mono ${
            relationship.related_model === null ? 'text-atlas-text-muted' : 'text-atlas-text'
          }`}
        >
          {target}
        </span>
      </div>
      <div className="flex justify-between gap-3 text-xs text-atlas-text-muted">
        <span className="shrink-0">{relationship.type}</span>
        {detail.length > 0 && <span className="truncate text-right">{detail.join(' · ')}</span>}
      </div>
    </div>
  );
}
