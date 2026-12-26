import { Row } from '../primitives';
import { shortType } from '../../../lib/php-types';
import { isListenerWiringDeclared } from '../../../types/analysis';
import type { ListenerMetadata } from '../../../types/analysis';

/**
 * Typed detail view for a listener node.
 *
 * What a listener handles is the reading this view is careful about. A
 * `$listen` array names both sides outright. A `handle()` type-hint leans
 * on Laravel's auto-discovery, which a project can switch off — so the
 * pairing is real in the code and may be absent at runtime. An
 * `Event::listen()` call is weaker still, since only the line that runs
 * decides it.
 *
 * A listener nothing wires is shown as such rather than hidden: it is
 * either dead code or wired somewhere static analysis cannot see.
 */
export function ListenerView({ meta }: { meta: ListenerMetadata }): React.JSX.Element {
  const declared = isListenerWiringDeclared(meta.source);

  return (
    <>
      <Row label="FQCN" value={meta.fqcn} />

      {meta.handles === null ? (
        <div className="flex justify-between gap-3 py-1 text-sm">
          <span className="shrink-0 text-atlas-text-muted">Handles</span>
          <span
            className="truncate text-right font-mono text-atlas-warning"
            title="Nothing in this codebase names the event for this listener: no $listen entry, no typed handle() parameter and no Event::listen() call."
          >
            not wired
          </span>
        </div>
      ) : (
        <div className="flex justify-between gap-3 py-1 text-sm">
          <span className="shrink-0 text-atlas-text-muted">Handles</span>
          <span
            className={`truncate text-right font-mono ${
              declared ? 'text-atlas-text' : 'text-atlas-warning'
            }`}
            title={
              declared
                ? 'Named outright in a provider’s $listen array.'
                : 'Inferred: taken from the handle() type-hint, or from an Event::listen() call. Auto-discovery can be switched off.'
            }
          >
            {shortType(meta.handles)}
            {declared ? '' : ' (inferred)'}
          </span>
        </div>
      )}

      <Row label="Wired by" value={wiringLabel(meta.source)} />

      <div className="flex justify-between gap-3 py-1 text-sm">
        <span className="shrink-0 text-atlas-text-muted">Execution</span>
        <span
          className={`truncate text-right font-mono ${
            meta.queued ? 'text-atlas-accent' : 'text-atlas-text'
          }`}
          title={
            meta.queued
              ? 'Implements ShouldQueue — Laravel runs this on a queue worker, not in the request.'
              : 'Runs inline, in the same request that dispatched the event.'
          }
        >
          {meta.queued ? 'queued' : 'synchronous'}
        </span>
      </div>

      {meta.queue !== null && <Row label="Queue" value={meta.queue} />}
      {meta.connection !== null && <Row label="Connection" value={meta.connection} />}
      {meta.abstract && <Row label="Kind" value="Abstract" />}

      {meta.methods.length > 0 && <Row label="Methods" value={meta.methods.join(', ')} />}
    </>
  );
}

function wiringLabel(source: ListenerMetadata['source']): string {
  if (source === 'declared') {
    return '$listen array';
  }

  if (source === 'type_hint') {
    return 'handle() type-hint';
  }

  if (source === 'runtime') {
    return 'Event::listen() call';
  }

  return 'nothing';
}
