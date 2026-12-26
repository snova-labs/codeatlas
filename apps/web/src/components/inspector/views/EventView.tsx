import { Group, Hierarchy, Row } from '../primitives';
import { shortType } from '../../../lib/php-types';
import { isListenerWiringDeclared } from '../../../types/analysis';
import type { EventListener, EventMetadata } from '../../../types/analysis';

/**
 * Typed detail view for an event node.
 *
 * Two things here are readings rather than facts, and the view says which.
 *
 * A listener paired by a `$listen` array was declared; one paired by its
 * `handle()` type-hint relies on Laravel's auto-discovery, which a project
 * can switch off — so the pairing is real in the code and may be absent at
 * runtime. One registered by an `Event::listen()` call is weaker still.
 *
 * "Nothing dispatches this" is the other. It means no dispatch CodeAtlas
 * can see, which is not the same as none at all: an event fired through a
 * variable, or from a package, leaves no trace static analysis can follow.
 */
export function EventView({ meta }: { meta: EventMetadata }): React.JSX.Element {
  const dispatched = meta.dispatched_by.length > 0;

  return (
    <>
      <Row label="FQCN" value={meta.fqcn} />

      {meta.implements_should_broadcast && (
        <div className="flex justify-between gap-3 py-1 text-sm">
          <span className="shrink-0 text-atlas-text-muted">Broadcast</span>
          <span
            className="truncate text-right font-mono text-atlas-accent"
            title="Implements ShouldBroadcast — this event leaves the application."
          >
            ShouldBroadcast
          </span>
        </div>
      )}

      {/* ShouldBroadcast has its own row above; listing it again under
          Implements said the same thing twice. */}
      <Hierarchy
        parent={null}
        interfaces={meta.interfaces.filter((name) => !name.endsWith('ShouldBroadcast'))}
        traits={meta.traits}
      />
      {meta.abstract && <Row label="Kind" value="Abstract" />}

      <Group title={`Payload (${String(meta.properties.length)})`}>
        {meta.properties.length === 0 ? (
          <Row label="Carries" value="nothing" />
        ) : (
          meta.properties.map((property) => (
            <Row
              key={property.name}
              label={property.name}
              value={property.type === null ? 'untyped' : shortType(property.type)}
            />
          ))
        )}
      </Group>

      <Group title={`Listeners (${String(meta.listeners.length)})`}>
        {meta.listeners.length === 0 ? (
          <span className="text-sm text-atlas-text-muted">Nothing listens to this event.</span>
        ) : (
          meta.listeners.map((listener) => <ListenerRow key={listener.fqcn} listener={listener} />)
        )}
      </Group>

      <Group title="Dispatched by">
        {dispatched ? (
          meta.dispatch_sites.map((site) => (
            <Row
              key={`${site.origin}:${String(site.line)}`}
              label={shortType(site.class) + (site.method === null ? '' : `::${site.method}`)}
              value={site.style === 'model_declaration' ? '$dispatchesEvents' : site.style}
            />
          ))
        ) : (
          <span
            className="text-sm text-atlas-warning"
            title="No dispatch CodeAtlas can see. An event fired through a variable, or from a package, leaves no trace static analysis can follow."
          >
            No dispatch found in this codebase.
          </span>
        )}
      </Group>
    </>
  );
}

function ListenerRow({ listener }: { listener: EventListener }): React.JSX.Element {
  const declared = isListenerWiringDeclared(listener.source);
  const detail: string[] = [];

  if (listener.queue !== null) {
    detail.push(`queue: ${listener.queue}`);
  }

  if (listener.connection !== null) {
    detail.push(`on: ${listener.connection}`);
  }

  return (
    <div className="py-1">
      <div className="flex justify-between gap-3 text-sm">
        <span className="truncate font-mono text-atlas-text" title={listener.fqcn}>
          {listener.name}
        </span>
        <span className="shrink-0 text-right text-xs text-atlas-text-muted">
          {listener.queued ? 'queued' : 'sync'}
        </span>
      </div>
      <div className="flex justify-between gap-3 text-xs">
        <span
          className={declared ? 'text-atlas-text-muted' : 'text-atlas-warning'}
          title={
            declared
              ? 'Named outright in a provider’s $listen array.'
              : 'Not declared: inferred from the handle() type-hint, or registered by an Event::listen() call. Auto-discovery can be switched off.'
          }
        >
          {wiringLabel(listener.source)}
        </span>
        {detail.length > 0 && (
          <span className="truncate text-right font-mono text-atlas-text-muted">
            {detail.join(' · ')}
          </span>
        )}
      </div>
    </div>
  );
}

function wiringLabel(source: EventListener['source']): string {
  if (source === 'declared') {
    return '$listen';
  }

  if (source === 'type_hint') {
    return 'handle() type-hint (inferred)';
  }

  if (source === 'runtime') {
    return 'Event::listen() (inferred)';
  }

  return 'not wired';
}
