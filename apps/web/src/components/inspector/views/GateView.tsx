import { Group, Row } from '../primitives';
import { shortType } from '../../../lib/php-types';
import type { AbilityCheck, GateMetadata } from '../../../types/analysis';

/**
 * Typed detail view for a gate node.
 *
 * A gate is an ability with no model behind it, so the questions differ
 * from a policy's.
 *
 * What decides it. A gate backed by `[ReportPolicy::class, 'view']` is
 * readable: the rule lives in a policy method this graph links to. A gate
 * defined as a closure is not, because reading what it returns would mean
 * running it — so it is shown as existing with no handler rather than
 * guessed at.
 *
 * Whether anything checks it. A gate nothing checks is dead, and so is
 * whatever policy method stands behind it.
 */
export function GateView({ meta }: { meta: GateMetadata }): React.JSX.Element {
  const neverChecked = meta.checks.length === 0;
  const advisoryOnly = meta.checks.length > 0 && !meta.checks.some((check) => check.enforces);

  return (
    <>
      <Row label="Ability" value={meta.ability} />

      {neverChecked && (
        <Finding
          label="Warning"
          value="never checked"
          title="This gate is defined but nothing in the scanned source checks it. Whatever decides it never runs."
        />
      )}

      {advisoryOnly && (
        <Finding
          label="Warning"
          value="advisory only"
          title="Every check of this gate reads a boolean and never throws, so nothing it decides stops a request by itself."
        />
      )}

      <Group title="Decided by">
        {meta.handler === null ? (
          <Finding
            label="Handler"
            value="closure"
            title="Defined inline as a closure. CodeAtlas never executes application code, so what this returns is not readable from the source."
            tone="text-atlas-text-muted"
          />
        ) : (
          <Row label="Handler" value={shortType(meta.handler)} />
        )}
        {meta.defined_in !== null && <Row label="Defined in" value={shortType(meta.defined_in)} />}
      </Group>

      <Group title="Checked by">
        {meta.checks.length === 0 ? (
          <span
            className="text-sm text-atlas-warning"
            title="No authorization check CodeAtlas can see reaches this gate."
          >
            No check found in this codebase.
          </span>
        ) : (
          meta.checks.map((check) => (
            <CheckRow key={`${check.class}:${String(check.line)}`} check={check} />
          ))
        )}
      </Group>
    </>
  );
}

function CheckRow({ check }: { check: AbilityCheck }): React.JSX.Element {
  return (
    <div className="flex justify-between gap-3 py-1 text-sm">
      <span
        className="truncate font-mono text-atlas-text-primary"
        title={`${check.class}${check.method === null ? '' : `::${check.method}`} (line ${String(check.line)})`}
      >
        {shortType(check.class)}
        {check.method === null ? '' : `::${check.method}`}
      </span>
      <span
        className={`shrink-0 text-right text-xs ${
          check.enforces ? 'text-atlas-text-muted' : 'text-atlas-warning'
        }`}
        title={
          check.enforces
            ? `Checked with ${check.style}; a denial stops the request.`
            : `Checked with ${check.style}; this returns a boolean the caller may ignore.`
        }
      >
        {check.style}
      </span>
    </div>
  );
}

function Finding({
  label,
  value,
  title,
  tone = 'text-atlas-warning',
}: {
  label: string;
  value: string;
  title: string;
  tone?: string;
}): React.JSX.Element {
  return (
    <div className="flex justify-between gap-3 py-1 text-sm">
      <span className="shrink-0 text-atlas-text-muted">{label}</span>
      <span className={`truncate text-right font-mono ${tone}`} title={title}>
        {value}
      </span>
    </div>
  );
}
