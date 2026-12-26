import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';

import { Inspector } from './Inspector';
import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { document, node } from '../../test-support/document';
import type { AnalysisNode } from '../../types/analysis';

const CONFIGURED = 'job::App\\Jobs\\SendInvoice';
const UNIQUE = 'job::App\\Jobs\\SettleOrder';
const UNTIL_PROCESSING = 'job::App\\Jobs\\ReleaseStock';
const IN_NAME_ONLY = 'job::App\\Jobs\\WarmCache';
const UNDISPATCHED = 'job::App\\Jobs\\PruneLogs';
const CHAINED = 'job::App\\Jobs\\Settle';
const REFERENCED = 'job::Vendor\\Package\\Jobs\\ThirdPartyJob';
const BARE = 'job::App\\Jobs\\Bare';

function jobNode(id: string, metadata: Record<string, unknown>): AnalysisNode {
  return node(id, {
    metadata: {
      namespace: 'App\\Jobs',
      queue: null,
      connection: null,
      tries: null,
      timeout: null,
      backoff: [],
      unique: false,
      uniqueness: null,
      batch: false,
      queued: true,
      abstract: false,
      chain: [],
      chains: [],
      middleware: [],
      methods: [],
      dispatched_by: [],
      dispatch_sites: [],
      referenced_only: false,
      ...metadata,
    },
  });
}

function site(overrides: Record<string, unknown>): Record<string, unknown> {
  return {
    origin: 'App\\Services\\OrderService::place',
    class: 'App\\Services\\OrderService',
    method: 'place',
    style: 'helper',
    delayed: false,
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
    jobNode(CONFIGURED, {
      fqcn: 'App\\Jobs\\SendInvoice',
      name: 'SendInvoice',
      queue: 'invoices',
      connection: 'redis',
      tries: 5,
      timeout: 120,
      backoff: [10, 30, 60],
      batch: true,
      middleware: ['Illuminate\\Queue\\Middleware\\RateLimited'],
      methods: ['handle', 'failed'],
      dispatched_by: ['App\\Services\\OrderService::place'],
      dispatch_sites: [site({ style: 'static', delayed: true })],
    }),
    jobNode(UNIQUE, {
      fqcn: 'App\\Jobs\\SettleOrder',
      name: 'SettleOrder',
      unique: true,
      uniqueness: 'unique',
      dispatched_by: ['App\\Services\\OrderService::place'],
      dispatch_sites: [site({})],
    }),
    jobNode(UNTIL_PROCESSING, {
      fqcn: 'App\\Jobs\\ReleaseStock',
      name: 'ReleaseStock',
      unique: true,
      uniqueness: 'until_processing',
      dispatched_by: ['App\\Services\\OrderService::place'],
      dispatch_sites: [site({})],
    }),
    jobNode(IN_NAME_ONLY, {
      fqcn: 'App\\Jobs\\WarmCache',
      name: 'WarmCache',
      dispatched_by: ['App\\Services\\OrderService::refresh'],
      dispatch_sites: [site({ method: 'refresh', style: 'sync' })],
    }),
    jobNode(UNDISPATCHED, { fqcn: 'App\\Jobs\\PruneLogs', name: 'PruneLogs' }),
    jobNode(CHAINED, {
      fqcn: 'App\\Jobs\\Settle',
      name: 'Settle',
      chain: ['App\\Jobs\\Notify'],
      chains: [
        {
          jobs: ['App\\Jobs\\SendInvoice', 'App\\Jobs\\Settle', 'App\\Jobs\\Notify'],
          origin: 'App\\Services\\OrderService::chained',
          line: 40,
        },
      ],
      dispatched_by: ['App\\Services\\OrderService::chained'],
    }),
    jobNode(REFERENCED, {
      fqcn: 'Vendor\\Package\\Jobs\\ThirdPartyJob',
      name: 'ThirdPartyJob',
      namespace: 'Vendor\\Package\\Jobs',
      queued: false,
      referenced_only: true,
      dispatched_by: ['App\\Console\\Commands\\NightlyRun::handle'],
      dispatch_sites: [
        site({
          origin: 'App\\Console\\Commands\\NightlyRun::handle',
          class: 'App\\Console\\Commands\\NightlyRun',
          method: 'handle',
        }),
      ],
    }),
    jobNode(BARE, { fqcn: 'App\\Jobs\\Bare', name: 'Bare', queued: false }),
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

describe('Inspector — job view', function () {
  it('shows the queue configuration', () => {
    select(CONFIGURED);

    expect(rowValue('Queue')).toBe('invoices');
    expect(rowValue('Connection')).toBe('redis');
    expect(rowValue('Tries')).toBe('5');
    expect(rowValue('Timeout')).toBe('120s');
  });

  it('renders a backoff list as the sequence it is', () => {
    select(CONFIGURED);

    expect(rowValue('Backoff')).toBe('10s → 30s → 60s');
  });

  it('says a value comes from config rather than inventing one', () => {
    // Laravel's defaults live in config, which static analysis of the
    // class cannot see. Printing "3" here would be a guess.
    select(UNDISPATCHED);

    expect(rowValue('Queue')).toBe('default (from config)');
    expect(rowValue('Tries')).toBe('default');
    expect(rowValue('Backoff')).toBe('default');
  });

  it('marks a queued job as queued and a plain one as inline', () => {
    select(CONFIGURED);
    expect(rowValue('Queued')).toBe('ShouldQueue');

    useGraphStore.setState({ selectedNodeId: BARE });
    render(<Inspector />);
    expect(screen.getAllByText('runs inline').length).toBeGreaterThan(0);
  });

  it('keeps the two uniqueness contracts apart', () => {
    // The difference decides whether a crashed worker blocks the job
    // forever, so flattening both to "unique" would lose the point.
    select(UNIQUE);
    expect(rowValue('Unique')).toBe('until finished');

    useGraphStore.setState({ selectedNodeId: UNTIL_PROCESSING });
    render(<Inspector />);
    expect(screen.getAllByText('until processing').length).toBeGreaterThan(0);
  });

  it('shows batchable only when the job is', () => {
    select(CONFIGURED);
    expect(rowValue('Batchable')).toBe('yes');

    useGraphStore.setState({ selectedNodeId: UNDISPATCHED });
    render(<Inspector />);
    expect(screen.queryByText('Batchable')).toBeNull();
  });

  it('warns about a ShouldQueue job that never reaches a queue', () => {
    // Invisible from the class: every dispatch of it runs inline.
    select(IN_NAME_ONLY);

    expect(screen.getByText('never actually queued')).toBeInTheDocument();
  });

  it('does not warn about a job that is genuinely queued', () => {
    select(CONFIGURED);

    expect(screen.queryByText('never actually queued')).toBeNull();
  });

  it('does not warn about a chained job with no dispatch call of its own', () => {
    // A chain queues. With no call sites, "every dispatch runs inline" is
    // vacuously true — the reading that produced the wrong tag in the
    // analyzer, and would produce the wrong warning here.
    select(CHAINED);

    expect(screen.queryByText('never actually queued')).toBeNull();
  });

  it('lists each dispatch site with its style', () => {
    select(CONFIGURED);

    expect(screen.getByText('OrderService::place')).toBeInTheDocument();
    expect(screen.getByText(/static/)).toBeInTheDocument();
  });

  it('marks a delayed dispatch', () => {
    select(CONFIGURED);

    expect(screen.getByText(/delayed/)).toBeInTheDocument();
  });

  it('shows the chain in the order it runs', () => {
    select(CHAINED);

    expect(screen.getByText('SendInvoice → Settle → Notify')).toBeInTheDocument();
    expect(screen.getByText('App\\Services\\OrderService::chained')).toBeInTheDocument();
  });

  it('names where a chain-only job was set in motion', () => {
    select(CHAINED);

    expect(screen.queryByText('No dispatch found in this codebase.')).toBeNull();
    expect(screen.getByText('OrderService::chained')).toBeInTheDocument();
  });

  it('says plainly when nothing dispatches a job', () => {
    select(UNDISPATCHED);

    expect(screen.getByText('No dispatch found in this codebase.')).toBeInTheDocument();
  });

  it('marks a job whose class is not in the scanned source', () => {
    select(REFERENCED);

    expect(screen.getByText('not in this codebase')).toBeInTheDocument();
  });

  it('lists queue middleware', () => {
    select(CONFIGURED);

    expect(screen.getByText('RateLimited')).toBeInTheDocument();
  });

  it('lists the methods the job declares', () => {
    select(CONFIGURED);

    expect(rowValue('Declares')).toBe('handle(), failed()');
  });

  it('falls back to generic rows for a job whose metadata does not match', () => {
    // The guard is a validity check, not the discriminator: a malformed
    // node should degrade, not throw.
    useAnalysisStore.setState({
      document: document({
        nodes: [node('job::App\\Jobs\\Broken', { metadata: { fqcn: 'App\\Jobs\\Broken' } })],
        edges: [],
      }),
    });
    useGraphStore.setState({ selectedNodeId: 'job::App\\Jobs\\Broken' });
    render(<Inspector />);

    expect(screen.getByText('fqcn')).toBeInTheDocument();
    expect(screen.queryByText('Backoff')).toBeNull();
  });
});
