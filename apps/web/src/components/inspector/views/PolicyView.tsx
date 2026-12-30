import { Group, Hierarchy, Row } from '../primitives';
import { shortType } from '../../../lib/php-types';
import { isPolicyModelDeclared } from '../../../types/analysis';
import type { AbilityCheck, PolicyMetadata } from '../../../types/analysis';

/**
 * Typed detail view for a policy node.
 *
 * A policy file always looks like working authorization. What it cannot
 * show is whether anything actually checks it, and against what. Four
 * things here say what the file cannot.
 *
 * Which model this guards, and whether the code said so. A registration,
 * an attribute and a type hint are all written down; the naming
 * convention is CodeAtlas reading `TagPolicy` and finding a `Tag`. That
 * guess is marked, because acting on it when it is wrong means believing
 * a model is guarded when nothing guards it.
 *
 * Whether anything checks it at all. A policy nothing checks is dead code
 * that reads exactly like a working rule — the single most valuable thing
 * this analyzer finds.
 *
 * Whether the checks enforce. `$this->authorize()` throws and stops the
 * request; `Gate::allows()` returns a boolean the caller may ignore. A
 * policy reached only by the second kind decides nothing on its own.
 *
 * Abilities that are checked but not declared. Laravel falls through to
 * before() or denies, so a typo in an ability name fails closed and
 * silently — nothing in the policy names it.
 */
export function PolicyView({ meta }: { meta: PolicyMetadata }): React.JSX.Element {
  const inferred = meta.model_source !== null && !isPolicyModelDeclared(meta.model_source);
  const neverChecked = meta.checks.length === 0 && !meta.backs_gate && !meta.abstract;
  const advisoryOnly = meta.checks.length > 0 && !meta.checks.some((check) => check.enforces);

  return (
    <>
      <Row label="FQCN" value={meta.fqcn} />

      {meta.abstract && <Row label="Kind" value="Abstract" />}

      {neverChecked && (
        <Finding
          label="Warning"
          value="never checked"
          title="Nothing in the scanned source checks any ability of this policy. The rules here are written but unreachable — the policy reads exactly like working authorization."
        />
      )}

      {advisoryOnly && (
        <Finding
          label="Warning"
          value="advisory only"
          title="Every check that reaches this policy reads a boolean and never throws, so nothing it decides stops a request by itself. The caller has to act on the answer."
        />
      )}

      <Group title="Guards">
        {meta.model === null ? (
          <Finding
            label="Model"
            value="none found"
            title="No registration, attribute, ability type hint or matching model name paired this policy to a model. Reported rather than guessed."
          />
        ) : (
          <>
            <Row label="Model" value={shortType(meta.model)} />
            {inferred ? (
              <Finding
                label="Paired by"
                value="naming convention"
                title={`Nothing in the code pairs this policy to ${meta.model}. CodeAtlas matched the class name against a scanned model, which is a guess, not a fact about the source.`}
              />
            ) : (
              <Row label="Paired by" value={sourceLabel(meta.model_source)} />
            )}
          </>
        )}
        <Row label="Registered" value={meta.registered ? 'yes' : 'by convention'} />
      </Group>

      {(meta.before_hook || meta.after_hook) && (
        <Group title="Hooks">
          {meta.before_hook && (
            <Finding
              label="before()"
              value="runs first"
              title="before() runs ahead of every ability and can grant or deny them all. An ability below may never be consulted."
              tone="text-atlas-text-primary"
            />
          )}
          {meta.after_hook && <Row label="after()" value="runs last" />}
        </Group>
      )}

      <Group title={`Abilities (${String(meta.abilities.length)})`}>
        {meta.abilities.length === 0 ? (
          <span className="text-sm text-atlas-text-muted">None declared.</span>
        ) : (
          meta.abilities.map((ability) => (
            <AbilityRow
              key={ability.name}
              name={ability.name}
              unchecked={meta.unchecked_abilities.includes(ability.name)}
            />
          ))
        )}
      </Group>

      {meta.unimplemented_abilities.length > 0 && (
        <Group title="Checked but not declared">
          {meta.unimplemented_abilities.map((name) => (
            <Finding
              key={name}
              label={`${name}()`}
              value="missing"
              title={`Something checks '${name}', but this policy does not declare it. Laravel falls through to before() or denies, so the check fails closed and silently.`}
            />
          ))}
        </Group>
      )}

      <Group title="Checked by">
        {meta.checks.length === 0 ? (
          meta.backs_gate ? (
            <span
              className="text-sm text-atlas-text-muted"
              title="Reached as the handler of a gate that something checks, rather than by a call naming this policy."
            >
              Through a gate.
            </span>
          ) : (
            <span
              className="text-sm text-atlas-warning"
              title="No authorization check CodeAtlas can see reaches this policy."
            >
              No check found in this codebase.
            </span>
          )
        ) : (
          meta.checks.map((check) => (
            <CheckRow key={`${check.class}:${String(check.line)}:${check.ability}`} check={check} />
          ))
        )}
      </Group>

      <Hierarchy parent={meta.parent} interfaces={meta.interfaces} traits={meta.traits} />
    </>
  );
}

function sourceLabel(source: PolicyMetadata['model_source']): string {
  switch (source) {
    case 'registered':
      return 'provider registration';
    case 'attribute':
      return '#[UsePolicy] attribute';
    case 'type_hint':
      return 'ability type hint';
    case 'convention':
      return 'naming convention';
    default:
      return 'unknown';
  }
}

function AbilityRow({ name, unchecked }: { name: string; unchecked: boolean }): React.JSX.Element {
  return (
    <div className="flex justify-between gap-3 py-0.5 text-sm">
      <span className="truncate font-mono text-atlas-text-primary">{name}()</span>
      {unchecked && (
        <span
          className="shrink-0 text-right text-xs text-atlas-warning"
          title="Declared here, but no check anywhere names this ability."
        >
          unchecked
        </span>
      )}
    </div>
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
        {check.ability} · {check.style}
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
