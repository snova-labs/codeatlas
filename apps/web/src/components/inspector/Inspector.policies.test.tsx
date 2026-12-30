import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';

import { Inspector } from './Inspector';
import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { document, node } from '../../test-support/document';
import type { AnalysisNode } from '../../types/analysis';

const REGISTERED = 'policy::App\\Policies\\OrderPolicy';
const ATTRIBUTED = 'policy::App\\Policies\\InvoicePolicy';
const INFERRED = 'policy::App\\Policies\\TagPolicy';
const DEAD = 'policy::App\\Policies\\AuditLogPolicy';
const ADVISORY = 'policy::App\\Policies\\ReceiptPolicy';
const NO_MODEL = 'policy::App\\Policies\\ReportPolicy';
const BASE = 'policy::App\\Policies\\BasePolicy';
const BEHIND_GATE = 'policy::App\\Policies\\DashboardPolicy';

const GATE_HANDLER = 'gate::view-reports';
const GATE_CLOSURE = 'gate::access-admin-panel';
const GATE_DEAD = 'gate::impersonate-user';

function ability(name: string): Record<string, unknown> {
  return {
    name,
    visibility: 'public',
    static: false,
    parameters: [],
    return_type: 'bool',
    line: 10,
  };
}

function check(overrides: Record<string, unknown> = {}): Record<string, unknown> {
  return {
    class: 'App\\Http\\Controllers\\OrderController',
    method: 'show',
    ability: 'view',
    style: 'authorize',
    subject: 'App\\Models\\Order',
    enforces: true,
    route: null,
    line: 19,
    ...overrides,
  };
}

function policyNode(
  id: string,
  metadata: Record<string, unknown>,
  tags: string[] = [],
): AnalysisNode {
  return node(id, {
    tags,
    metadata: {
      namespace: 'App\\Policies',
      model: null,
      model_source: null,
      registered: false,
      abilities: [],
      before_hook: false,
      after_hook: false,
      checked_by: [],
      checks: [],
      unimplemented_abilities: [],
      unchecked_abilities: [],
      backs_gate: false,
      parent: null,
      interfaces: [],
      traits: [],
      abstract: false,
      line_start: 1,
      line_end: 40,
      ...metadata,
    },
  });
}

function gateNode(id: string, metadata: Record<string, unknown>): AnalysisNode {
  return node(id, {
    metadata: {
      defined_in: 'App\\Providers\\AuthServiceProvider',
      handler: null,
      closure: true,
      checked_by: [],
      checks: [],
      line: 20,
      ...metadata,
    },
  });
}

/** Read the value shown beside a property label, so assertions address one row. */
function rowValue(label: string): string {
  const cell = screen.getByText(label);
  const row = cell.parentElement;

  if (row === null || row.lastElementChild === null) {
    throw new Error(`No value rendered beside "${label}".`);
  }

  return row.lastElementChild.textContent ?? '';
}

const doc = document({
  nodes: [
    policyNode(
      REGISTERED,
      {
        fqcn: 'App\\Policies\\OrderPolicy',
        name: 'OrderPolicy',
        model: 'App\\Models\\Order',
        model_source: 'registered',
        registered: true,
        abilities: [ability('viewAny'), ability('view'), ability('update'), ability('delete')],
        before_hook: true,
        checked_by: ['App\\Http\\Controllers\\OrderController'],
        checks: [check(), check({ ability: 'update', method: 'update', line: 27 })],
        unimplemented_abilities: ['archive'],
        unchecked_abilities: ['viewAny', 'delete'],
        traits: ['Illuminate\\Auth\\Access\\HandlesAuthorization'],
      },
      ['has-before-hook', 'missing-abilities'],
    ),
    policyNode(ATTRIBUTED, {
      fqcn: 'App\\Policies\\InvoicePolicy',
      name: 'InvoicePolicy',
      model: 'App\\Models\\Invoice',
      model_source: 'attribute',
      registered: true,
      abilities: [ability('view')],
      checked_by: ['App\\Http\\Controllers\\InvoiceController'],
      checks: [check({ class: 'App\\Http\\Controllers\\InvoiceController' })],
    }),
    policyNode(
      INFERRED,
      {
        fqcn: 'App\\Policies\\TagPolicy',
        name: 'TagPolicy',
        model: 'App\\Models\\Tag',
        model_source: 'convention',
        abilities: [ability('viewAny')],
        checked_by: ['web.php'],
        checks: [
          check({
            class: 'web.php',
            method: null,
            style: 'middleware',
            route: 'get::/tags',
          }),
        ],
      },
      ['convention-only', 'model-inferred'],
    ),
    policyNode(
      DEAD,
      {
        fqcn: 'App\\Policies\\AuditLogPolicy',
        name: 'AuditLogPolicy',
        model: 'App\\Models\\AuditLog',
        model_source: 'type_hint',
        abilities: [ability('view'), ability('delete')],
      },
      ['convention-only', 'never-checked'],
    ),
    policyNode(
      ADVISORY,
      {
        fqcn: 'App\\Policies\\ReceiptPolicy',
        name: 'ReceiptPolicy',
        model: 'App\\Models\\Receipt',
        model_source: 'type_hint',
        abilities: [ability('view')],
        checked_by: ['App\\Services\\ReceiptService'],
        checks: [
          check({ class: 'App\\Services\\ReceiptService', style: 'gate_allows', enforces: false }),
        ],
      },
      ['advisory-only'],
    ),
    policyNode(
      NO_MODEL,
      { fqcn: 'App\\Policies\\ReportPolicy', name: 'ReportPolicy', abilities: [ability('view')] },
      ['no-model', 'never-checked'],
    ),
    policyNode(BASE, { fqcn: 'App\\Policies\\BasePolicy', name: 'BasePolicy', abstract: true }, [
      'abstract',
    ]),
    policyNode(BEHIND_GATE, {
      fqcn: 'App\\Policies\\DashboardPolicy',
      name: 'DashboardPolicy',
      abilities: [ability('view')],
      backs_gate: true,
    }),
    gateNode(GATE_HANDLER, {
      ability: 'view-reports',
      handler: 'App\\Policies\\ReportPolicy::view',
      closure: false,
      checked_by: ['App\\Http\\Controllers\\OrderController'],
      checks: [check({ ability: 'view-reports', style: 'gate_denies', enforces: false })],
    }),
    gateNode(GATE_CLOSURE, {
      ability: 'access-admin-panel',
      checked_by: ['App\\Services\\AdminService'],
      checks: [
        check({
          class: 'App\\Services\\AdminService',
          method: 'canEnterPanel',
          ability: 'access-admin-panel',
          style: 'gate_authorize',
        }),
      ],
    }),
    gateNode(GATE_DEAD, { ability: 'impersonate-user' }),
  ],
  edges: [],
});

function select(id: string): void {
  useAnalysisStore.setState({ document: doc });
  useGraphStore.setState({ selectedNodeId: id });
  render(<Inspector />);
}

beforeEach(() => {
  useAnalysisStore.setState({ document: null });
  useGraphStore.setState({ selectedNodeId: null });
});

describe('Inspector — policy view', function () {
  it('names the model and the route that paired it', () => {
    select(REGISTERED);

    expect(rowValue('Model')).toBe('Order');
    expect(rowValue('Paired by')).toBe('provider registration');
    expect(rowValue('Registered')).toBe('yes');
  });

  it('distinguishes an attribute pairing from a registration', () => {
    select(ATTRIBUTED);

    expect(rowValue('Paired by')).toBe('#[UsePolicy] attribute');
  });

  it('marks a model reached by naming convention alone as a guess', () => {
    select(INFERRED);

    // The distinction that matters: acting on a wrong guess means
    // believing a model is guarded when nothing guards it.
    expect(rowValue('Paired by')).toBe('naming convention');
    expect(rowValue('Registered')).toBe('by convention');
  });

  it('reports no model rather than inventing one', () => {
    select(NO_MODEL);

    expect(rowValue('Model')).toBe('none found');
  });

  it('warns that nothing checks a policy', () => {
    select(DEAD);

    expect(rowValue('Warning')).toBe('never checked');
    expect(screen.getByText('No check found in this codebase.')).toBeInTheDocument();
  });

  it('warns when every check only reads a boolean', () => {
    select(ADVISORY);

    expect(rowValue('Warning')).toBe('advisory only');
  });

  it('does not warn about a policy whose checks enforce', () => {
    select(REGISTERED);

    expect(screen.queryByText('advisory only')).toBeNull();
    expect(screen.queryByText('never checked')).toBeNull();
  });

  it('does not call an abstract base policy unchecked', () => {
    select(BASE);

    expect(screen.queryByText('never checked')).toBeNull();
    expect(rowValue('Kind')).toBe('Abstract');
  });

  it('explains a policy reached only through a gate', () => {
    select(BEHIND_GATE);

    expect(screen.getByText('Through a gate.')).toBeInTheDocument();
    expect(screen.queryByText('never checked')).toBeNull();
  });

  it('calls out a before() hook that can decide every ability', () => {
    select(REGISTERED);

    expect(rowValue('before()')).toBe('runs first');
  });

  it('marks each declared ability that nothing checks', () => {
    select(REGISTERED);

    expect(screen.getByText('Abilities (4)')).toBeInTheDocument();
    expect(screen.getAllByText('unchecked')).toHaveLength(2);
  });

  it('names an ability that is checked but never declared', () => {
    select(REGISTERED);

    expect(screen.getByText('Checked but not declared')).toBeInTheDocument();
    expect(rowValue('archive()')).toBe('missing');
  });

  it('shows each check with the style that says whether it enforces', () => {
    select(REGISTERED);

    expect(screen.getByText('view · authorize')).toBeInTheDocument();
    expect(screen.getByText('update · authorize')).toBeInTheDocument();
  });

  it('shows a route middleware check against the route file', () => {
    select(INFERRED);

    expect(screen.getByText('view · middleware')).toBeInTheDocument();
  });

  it('falls back to generic rows for a policy whose metadata does not match', () => {
    // The guard is a validity check, not the discriminator: a malformed
    // node should degrade, not throw.
    useAnalysisStore.setState({
      document: document({
        nodes: [
          node('policy::App\\Policies\\Broken', { metadata: { fqcn: 'App\\Policies\\Broken' } }),
        ],
        edges: [],
      }),
    });
    useGraphStore.setState({ selectedNodeId: 'policy::App\\Policies\\Broken' });
    render(<Inspector />);

    expect(screen.getByText('fqcn')).toBeInTheDocument();
    expect(screen.queryByText('Guards')).toBeNull();
  });
});

describe('Inspector — gate view', function () {
  it('names the policy method that decides a gate', () => {
    select(GATE_HANDLER);

    expect(rowValue('Ability')).toBe('view-reports');
    expect(rowValue('Handler')).toBe('ReportPolicy::view');
    expect(rowValue('Defined in')).toBe('AuthServiceProvider');
  });

  it('records a closure gate as existing rather than guessing what it returns', () => {
    select(GATE_CLOSURE);

    // CodeAtlas never executes application code, so a closure's result is
    // not readable from the source.
    expect(rowValue('Handler')).toBe('closure');
  });

  it('warns that nothing checks a gate', () => {
    select(GATE_DEAD);

    expect(rowValue('Warning')).toBe('never checked');
    expect(screen.getByText('No check found in this codebase.')).toBeInTheDocument();
  });

  it('warns when every check of a gate only reads a boolean', () => {
    select(GATE_HANDLER);

    expect(rowValue('Warning')).toBe('advisory only');
  });

  it('does not warn when a gate check enforces', () => {
    select(GATE_CLOSURE);

    expect(screen.queryByText('advisory only')).toBeNull();
    expect(screen.getByText('gate_authorize')).toBeInTheDocument();
  });

  it('falls back to generic rows for a gate whose metadata does not match', () => {
    useAnalysisStore.setState({
      document: document({
        nodes: [node('gate::broken', { metadata: { ability: 'broken' } })],
        edges: [],
      }),
    });
    useGraphStore.setState({ selectedNodeId: 'gate::broken' });
    render(<Inspector />);

    expect(screen.getByText('ability')).toBeInTheDocument();
    expect(screen.queryByText('Decided by')).toBeNull();
  });
});
