import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';

import { Inspector } from './Inspector';
import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { document, node } from '../../test-support/document';
import type { AnalysisNode } from '../../types/analysis';

const ORDER = 'model::App\\Models\\Order';
const CUSTOMER = 'model::App\\Models\\Customer';
const COMMENT = 'model::App\\Models\\Comment';
const LOCKED = 'model::App\\Models\\Secret';

function modelNode(id: string, metadata: Record<string, unknown>): AnalysisNode {
  return node(id, {
    metadata: {
      namespace: 'App\\Models',
      table: 'things',
      table_source: 'convention',
      relationships: [],
      scopes: [],
      casts: {},
      fillable: null,
      guarded: null,
      hidden: [],
      appends: [],
      observers: [],
      events: {},
      factory: null,
      parent: null,
      interfaces: [],
      traits: [],
      methods: [],
      abstract: false,
      ...metadata,
    },
  });
}

function relationship(overrides: Record<string, unknown>): Record<string, unknown> {
  return {
    id: 'model_relationship::App\\Models\\Order::rel',
    name: 'rel',
    type: 'hasMany',
    related_model: 'App\\Models\\OrderItem',
    foreign_key: null,
    local_key: null,
    pivot_table: null,
    through_model: null,
    to_many: true,
    polymorphic: false,
    line: 10,
    ...overrides,
  };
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
    modelNode(ORDER, {
      fqcn: 'App\\Models\\Order',
      name: 'Order',
      table: 'orders',
      table_source: 'declared',
      fillable: ['reference', 'status'],
      hidden: ['internal_note'],
      appends: ['display_total'],
      casts: { placed_at: 'datetime', total: 'decimal:2' },
      scopes: ['open', 'recent'],
      events: { created: 'App\\Events\\OrderPlaced' },
      observers: ['App\\Observers\\OrderObserver'],
      factory: 'Database\\Factories\\OrderFactory',
      traits: ['Illuminate\\Database\\Eloquent\\SoftDeletes'],
      relationships: [
        relationship({
          id: 'model_relationship::App\\Models\\Order::customer',
          name: 'customer',
          type: 'belongsTo',
          related_model: 'App\\Models\\Customer',
          foreign_key: 'customer_id',
          local_key: 'id',
          to_many: false,
        }),
        relationship({
          id: 'model_relationship::App\\Models\\Order::tags',
          name: 'tags',
          type: 'belongsToMany',
          related_model: 'App\\Models\\Tag',
          pivot_table: 'order_tag',
        }),
      ],
    }),
    modelNode(CUSTOMER, {
      fqcn: 'App\\Models\\Customer',
      name: 'Customer',
      table: 'customers',
      table_source: 'convention',
      guarded: [],
      relationships: [
        relationship({
          id: 'model_relationship::App\\Models\\Customer::invoices',
          name: 'invoices',
          type: 'hasManyThrough',
          related_model: 'App\\Models\\Invoice',
          through_model: 'App\\Models\\Order',
        }),
      ],
    }),
    modelNode(COMMENT, {
      fqcn: 'App\\Models\\Comment',
      name: 'Comment',
      table: 'comments',
      relationships: [
        relationship({
          id: 'model_relationship::App\\Models\\Comment::commentable',
          name: 'commentable',
          type: 'morphTo',
          related_model: null,
          to_many: false,
          polymorphic: true,
        }),
      ],
    }),
    modelNode(LOCKED, {
      fqcn: 'App\\Models\\Secret',
      name: 'Secret',
      table: 'secrets',
      guarded: ['id', 'token'],
    }),
  ],
  edges: [],
});

function select(id: string): void {
  useAnalysisStore.setState({ document: doc });
  useGraphStore.setState({ selectedNodeId: id });
  render(<Inspector />);
}

describe('Inspector — model view', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: null });
    useGraphStore.setState({ selectedNodeId: null });
  });

  it('shows the model identity and table', () => {
    select(ORDER);

    expect(screen.getByText('App\\Models\\Order')).toBeInTheDocument();
    expect(rowValue('Table')).toBe('orders');
  });

  it('marks a derived table as inferred and a declared one plainly', () => {
    select(CUSTOMER);
    expect(rowValue('Table')).toBe('customers (inferred)');
  });

  it('does not mark a declared table as inferred', () => {
    select(ORDER);
    expect(rowValue('Table')).not.toContain('inferred');
  });

  it('lists relationships with their type and target', () => {
    select(ORDER);

    expect(screen.getByText('customer')).toBeInTheDocument();
    expect(screen.getByText('belongsTo')).toBeInTheDocument();
    expect(screen.getByText('Customer')).toBeInTheDocument();
    expect(screen.getByText('Relationships (2)')).toBeInTheDocument();
  });

  it('shows the keys a relationship declares', () => {
    select(ORDER);
    expect(screen.getByText(/fk: customer_id/)).toBeInTheDocument();
    expect(screen.getByText(/local: id/)).toBeInTheDocument();
  });

  it('shows a pivot table rather than calling it a foreign key', () => {
    select(ORDER);
    expect(screen.getByText(/pivot: order_tag/)).toBeInTheDocument();
  });

  it('shows the intermediate model of a through relationship', () => {
    select(CUSTOMER);
    expect(screen.getByText(/through: Order/)).toBeInTheDocument();
  });

  /**
   * morphTo's target is decided at runtime by a stored type column, so the
   * view must say so rather than render an empty or invented target.
   */
  it('says a polymorphic relationship resolves at runtime', () => {
    select(COMMENT);

    expect(screen.getByText('commentable')).toBeInTheDocument();
    expect(screen.getByText('polymorphic (runtime)')).toBeInTheDocument();
  });

  it('lists scopes and casts', () => {
    select(ORDER);

    expect(rowValue('Local scopes')).toBe('open, recent');
    expect(rowValue('placed_at')).toBe('datetime');
    expect(rowValue('total')).toBe('decimal:2');
  });

  it('warns when mass-assignment protection is off', () => {
    select(CUSTOMER);
    expect(rowValue('Protection')).toBe('off ($guarded = [])');
  });

  it('does not warn for a model that guards columns', () => {
    select(LOCKED);

    expect(screen.queryByText('Protection')).not.toBeInTheDocument();
    expect(rowValue('Guarded')).toBe('id, token');
  });

  it('does not warn for a model that declares fillable', () => {
    select(ORDER);

    expect(screen.queryByText('Protection')).not.toBeInTheDocument();
    expect(rowValue('Fillable')).toBe('reference, status');
  });

  /**
   * A model that declares neither is not unguarded — Laravel's default
   * guards everything — so the view states what was found rather than
   * leaving the section blank.
   */
  it('says so when a model declares neither list', () => {
    select(COMMENT);
    expect(rowValue('Declared')).toBe('neither $fillable nor $guarded');
  });

  it('shows hidden and appended attributes', () => {
    select(ORDER);

    expect(rowValue('Hidden')).toBe('internal_note');
    expect(rowValue('Appends')).toBe('display_total');
  });

  it('shows dispatched events, observers and the factory', () => {
    select(ORDER);

    expect(rowValue('created')).toBe('OrderPlaced');
    expect(rowValue('Observed by')).toBe('OrderObserver');
    expect(rowValue('Factory')).toBe('OrderFactory');
  });

  it('omits sections a model has nothing for', () => {
    select(LOCKED);

    expect(screen.queryByText(/Relationships/)).not.toBeInTheDocument();
    expect(screen.queryByText(/Scopes/)).not.toBeInTheDocument();
    expect(screen.queryByText(/Casts/)).not.toBeInTheDocument();
    expect(screen.queryByText(/Observers/)).not.toBeInTheDocument();
  });

  /**
   * Controller, service, repository and model metadata all carry an fqcn
   * with methods, so dispatch is on node.type. A model must not be rendered
   * by the repository view.
   */
  it('renders the model view, not another class view', () => {
    select(ORDER);

    expect(screen.queryByText('Model source')).not.toBeInTheDocument();
    expect(screen.queryByText('Query methods')).not.toBeInTheDocument();
    expect(screen.getByText('Table')).toBeInTheDocument();
  });
});
