import { methodSignature, shortType } from '../../lib/php-types';
import type { ControllerDependency, ControllerMethod } from '../../types/analysis';

/** A label/value pair — the Inspector's basic unit. */
export function Row({ label, value }: { label: string; value: string }): React.JSX.Element {
  return (
    <div className="flex justify-between gap-3 py-1 text-sm">
      <span className="shrink-0 text-atlas-text-muted">{label}</span>
      <span className="truncate text-right font-mono text-atlas-text-primary" title={value}>
        {value}
      </span>
    </div>
  );
}

/** A titled group of rows inside the properties panel. */
export function Group({
  title,
  children,
}: {
  title: string;
  children: React.ReactNode;
}): React.JSX.Element {
  return (
    <div className="mt-2">
      <h4 className="mb-1 text-xs font-semibold uppercase tracking-wide text-atlas-text-muted">
        {title}
      </h4>
      {children}
    </div>
  );
}

/**
 * One method: signature, attributes, and — where the analyzer resolved them —
 * what it calls and which query-builder methods it uses.
 */
export function MethodRow({ method }: { method: ControllerMethod }): React.JSX.Element {
  const calls = method.calls ?? [];
  const queries = method.queries ?? [];

  return (
    <div className="py-1">
      <div className="flex items-baseline gap-2 text-sm">
        <span
          className={`shrink-0 text-xs ${
            method.visibility === 'public' ? 'text-atlas-success' : 'text-atlas-text-muted'
          }`}
        >
          {method.visibility}
        </span>
        <span
          className="truncate font-mono text-atlas-text-primary"
          title={methodSignature(method)}
        >
          {methodSignature(method)}
        </span>
      </div>
      {method.attributes.length > 0 && (
        <div className="truncate pl-12 text-xs text-atlas-text-muted">
          #[{method.attributes.map((a) => a.split('\\').pop()).join(', ')}]
        </div>
      )}
      {queries.length > 0 && (
        <div
          className="truncate pl-12 font-mono text-xs text-atlas-text-muted"
          title={queries.join(' → ')}
        >
          <span aria-hidden>⛁ </span>
          {queries.join('()→')}()
        </div>
      )}
      {calls.length > 0 && (
        <div
          className="truncate pl-12 font-mono text-xs text-atlas-text-secondary"
          title={calls.join('\n')}
        >
          <span aria-hidden>→ </span>
          {calls.map(shortType).join(', ')}
        </div>
      )}
    </div>
  );
}

/** Constructor-injected dependencies. */
export function Dependencies({
  dependencies,
}: {
  dependencies: ControllerDependency[];
}): React.JSX.Element | null {
  if (dependencies.length === 0) {
    return null;
  }

  return (
    <Group title="Dependencies">
      {dependencies.map((dep) => (
        <Row key={dep.parameter} label={`$${dep.parameter}`} value={shortType(dep.fqcn)} />
      ))}
    </Group>
  );
}

/** Methods, if the analyzer produced any. */
export function Methods({ methods }: { methods: ControllerMethod[] }): React.JSX.Element | null {
  if (methods.length === 0) {
    return null;
  }

  return (
    <Group title="Methods">
      {methods.map((method) => (
        <MethodRow key={method.name} method={method} />
      ))}
    </Group>
  );
}

/** Extends / implements / uses, shared by every class-shaped node type. */
export function Hierarchy({
  parent,
  interfaces,
  traits,
}: {
  parent: string | null;
  interfaces: string[];
  traits: string[];
}): React.JSX.Element {
  return (
    <>
      {parent !== null && <Row label="Extends" value={shortType(parent)} />}
      {interfaces.length > 0 && (
        <Row label="Implements" value={interfaces.map(shortType).join(', ')} />
      )}
      {traits.length > 0 && <Row label="Traits" value={traits.map(shortType).join(', ')} />}
    </>
  );
}
