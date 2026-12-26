import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';

import { Inspector } from './Inspector';
import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { document, node } from '../../test-support/document';
import type { AnalysisNode } from '../../types/analysis';

const PLACED = 'event::App\\Events\\OrderPlaced';
const SHIPPED = 'event::App\\Events\\OrderShipped';
const ORPHAN = 'event::App\\Events\\CacheCleared';
const MARKER = 'event::App\\Events\\Marker';

const QUEUED = 'listener::App\\Listeners\\SendOrderConfirmation';
const SYNC = 'listener::App\\Listeners\\RecordOrderMetrics';
const UNWIRED = 'listener::App\\Listeners\\Dangling';
const RUNTIME = 'listener::App\\Listeners\\LogRawPayload';

function eventNode(id: string, metadata: Record<string, unknown>): AnalysisNode {
  return node(id, {
    metadata: {
      namespace: 'App\\Events',
      listeners: [],
      dispatched_by: [],
      dispatch_sites: [],
      properties: [],
      implements_should_broadcast: false,
      abstract: false,
      interfaces: [],
      traits: [],
      ...metadata,
    },
  });
}

function listenerNode(id: string, metadata: Record<string, unknown>): AnalysisNode {
  return node(id, {
    metadata: {
      namespace: 'App\\Listeners',
      handles: null,
      source: null,
      queued: false,
      queue: null,
      connection: null,
      abstract: false,
      methods: [],
      ...metadata,
    },
  });
}

function listener(overrides: Record<string, unknown>): Record<string, unknown> {
  return {
    fqcn: 'App\\Listeners\\Thing',
    name: 'Thing',
    queued: false,
    queue: null,
    connection: null,
    source: 'declared',
    ...overrides,
  };
}

function site(overrides: Record<string, unknown>): Record<string, unknown> {
  return {
    origin: 'App\\Services\\OrderService::place',
    class: 'App\\Services\\OrderService',
    method: 'place',
    style: 'helper',
    line: 12,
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
    eventNode(PLACED, {
      fqcn: 'App\\Events\\OrderPlaced',
      name: 'OrderPlaced',
      properties: [
        { name: 'order', type: 'App\\Models\\Order' },
        { name: 'note', type: null },
      ],
      listeners: [
        listener({
          fqcn: 'App\\Listeners\\SendOrderConfirmation',
          name: 'SendOrderConfirmation',
          queued: true,
          queue: 'emails',
          connection: 'redis',
          source: 'type_hint',
        }),
        listener({
          fqcn: 'App\\Listeners\\RecordOrderMetrics',
          name: 'RecordOrderMetrics',
          source: 'declared',
        }),
      ],
      dispatched_by: ['App\\Services\\OrderService::place', 'App\\Models\\Order::created'],
      dispatch_sites: [
        site({}),
        site({
          origin: 'App\\Models\\Order::created',
          class: 'App\\Models\\Order',
          method: 'created',
          style: 'model_declaration',
          line: 20,
        }),
      ],
    }),
    eventNode(SHIPPED, {
      fqcn: 'App\\Events\\OrderShipped',
      name: 'OrderShipped',
      implements_should_broadcast: true,
      interfaces: ['Illuminate\\Contracts\\Broadcasting\\ShouldBroadcast'],
      dispatched_by: ['App\\Services\\OrderService::ship'],
      dispatch_sites: [site({ origin: 'App\\Services\\OrderService::ship', method: 'ship' })],
    }),
    eventNode(ORPHAN, {
      fqcn: 'App\\Events\\CacheCleared',
      name: 'CacheCleared',
    }),
    eventNode(MARKER, {
      fqcn: 'App\\Events\\Marker',
      name: 'Marker',
      abstract: true,
    }),
    listenerNode(QUEUED, {
      fqcn: 'App\\Listeners\\SendOrderConfirmation',
      name: 'SendOrderConfirmation',
      handles: 'App\\Events\\OrderPlaced',
      source: 'type_hint',
      queued: true,
      queue: 'emails',
      connection: 'redis',
      methods: ['handle', 'failed'],
    }),
    listenerNode(SYNC, {
      fqcn: 'App\\Listeners\\RecordOrderMetrics',
      name: 'RecordOrderMetrics',
      handles: 'App\\Events\\OrderPlaced',
      source: 'declared',
      methods: ['handle'],
    }),
    listenerNode(RUNTIME, {
      fqcn: 'App\\Listeners\\LogRawPayload',
      name: 'LogRawPayload',
      handles: 'App\\Events\\OrderShipped',
      source: 'runtime',
    }),
    listenerNode(UNWIRED, {
      fqcn: 'App\\Listeners\\Dangling',
      name: 'Dangling',
    }),
  ],
});

function select(id: string): void {
  useAnalysisStore.setState({ document: doc });
  useGraphStore.setState({ selectedNodeId: id });
  render(<Inspector />);
}

describe('Inspector — event view', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: null });
    useGraphStore.setState({ selectedNodeId: null });
  });

  it('shows the event identity', () => {
    select(PLACED);

    expect(screen.getByText('App\\Events\\OrderPlaced')).toBeInTheDocument();
  });

  it('lists the payload with its types', () => {
    select(PLACED);

    expect(rowValue('order')).toBe('Order');
    expect(rowValue('note')).toBe('untyped');
  });

  it('says plainly when an event carries no payload', () => {
    select(ORPHAN);

    expect(rowValue('Carries')).toBe('nothing');
  });

  it('marks a broadcast event', () => {
    select(SHIPPED);

    expect(rowValue('Broadcast')).toBe('ShouldBroadcast');
  });

  it('does not mark an event that does not broadcast', () => {
    select(PLACED);

    expect(screen.queryByText('Broadcast')).not.toBeInTheDocument();
  });

  it('lists listeners with how they run', () => {
    select(PLACED);

    expect(screen.getByText('SendOrderConfirmation')).toBeInTheDocument();
    expect(screen.getByText('queued')).toBeInTheDocument();
    expect(screen.getByText('sync')).toBeInTheDocument();
    expect(screen.getByText('queue: emails · on: redis')).toBeInTheDocument();
  });

  it('distinguishes a declared pairing from an inferred one', () => {
    // A $listen entry names both sides; a handle() type-hint leans on
    // auto-discovery, which a project can switch off.
    select(PLACED);

    expect(screen.getByText('$listen')).toBeInTheDocument();
    expect(screen.getByText('handle() type-hint (inferred)')).toBeInTheDocument();
  });

  it('says when nothing listens to an event', () => {
    select(SHIPPED);

    expect(screen.getByText('Nothing listens to this event.')).toBeInTheDocument();
  });

  it('lists where an event is dispatched from', () => {
    select(PLACED);

    expect(rowValue('OrderService::place')).toBe('helper');
  });

  it('names a model declaration rather than calling it a call site', () => {
    // Laravel fires $dispatchesEvents; no line of code does.
    select(PLACED);

    expect(rowValue('Order::created')).toBe('$dispatchesEvents');
  });

  it('warns when no dispatch was found, without claiming there is none', () => {
    select(ORPHAN);

    expect(screen.getByText('No dispatch found in this codebase.')).toBeInTheDocument();
  });

  it('marks an abstract event', () => {
    select(MARKER);

    expect(rowValue('Kind')).toBe('Abstract');
  });
});

describe('Inspector — listener view', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: null });
    useGraphStore.setState({ selectedNodeId: null });
  });

  it('shows what a listener handles', () => {
    select(SYNC);

    expect(rowValue('Handles')).toBe('OrderPlaced');
  });

  it('marks an inferred pairing as inferred', () => {
    select(QUEUED);

    expect(rowValue('Handles')).toBe('OrderPlaced (inferred)');
  });

  it('does not mark a declared pairing as inferred', () => {
    select(SYNC);

    expect(rowValue('Handles')).not.toContain('inferred');
  });

  it('names what wired the listener', () => {
    select(SYNC);
    expect(rowValue('Wired by')).toBe('$listen array');
  });

  it('names a runtime registration as the weakest wiring', () => {
    select(RUNTIME);

    expect(rowValue('Handles')).toBe('OrderShipped (inferred)');
    expect(rowValue('Wired by')).toBe('Event::listen() call');
  });

  it('shows a listener nothing wires rather than hiding it', () => {
    // Either dead code, or wired somewhere static analysis cannot see.
    select(UNWIRED);

    expect(rowValue('Handles')).toBe('not wired');
    expect(rowValue('Wired by')).toBe('nothing');
  });

  it('shows how a listener runs, and on which queue', () => {
    select(QUEUED);

    expect(rowValue('Execution')).toBe('queued');
    expect(rowValue('Queue')).toBe('emails');
    expect(rowValue('Connection')).toBe('redis');
  });

  it('shows a synchronous listener as running inline', () => {
    select(SYNC);

    expect(rowValue('Execution')).toBe('synchronous');
    expect(screen.queryByText('Queue')).not.toBeInTheDocument();
  });

  it('lists the listener methods', () => {
    select(QUEUED);

    expect(rowValue('Methods')).toBe('handle, failed');
  });
});
