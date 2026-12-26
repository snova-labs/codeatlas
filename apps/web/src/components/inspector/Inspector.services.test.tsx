import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';

import { Inspector } from './Inspector';
import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { document, node } from '../../test-support/document';
import type { AnalysisNode } from '../../types/analysis';

const SERVICE = 'service::App\\Services\\OrderService';
const BOUND = 'service::App\\Services\\ReportService';
const ABSTRACT = 'service::App\\Services\\AbstractService';

function serviceNode(id: string, metadata: Record<string, unknown>): AnalysisNode {
  return node(id, {
    metadata: {
      namespace: 'App\\Services',
      parent: null,
      interface: null,
      interfaces: [],
      traits: [],
      methods: [],
      dependencies: [],
      abstract: false,
      ...metadata,
    },
  });
}

const doc = document({
  nodes: [
    serviceNode(SERVICE, {
      fqcn: 'App\\Services\\OrderService',
      name: 'OrderService',
      traits: ['App\\Support\\Concerns\\Paginates'],
      dependencies: [
        { fqcn: 'App\\Repositories\\OrderRepository', parameter: 'orders', type: 'constructor' },
      ],
      methods: [
        {
          name: 'recent',
          visibility: 'public',
          parameters: [],
          return_type: 'array',
          attributes: [],
          line_start: 13,
          line_end: 16,
          calls: ['App\\Repositories\\OrderRepository::recent'],
        },
      ],
    }),
    serviceNode(BOUND, {
      fqcn: 'App\\Services\\ReportService',
      name: 'ReportService',
      interface: 'App\\Support\\Contracts\\ReportServiceInterface',
      interfaces: ['App\\Support\\Contracts\\ReportServiceInterface'],
    }),
    serviceNode(ABSTRACT, {
      fqcn: 'App\\Services\\AbstractService',
      name: 'AbstractService',
      abstract: true,
    }),
  ],
});

describe('Inspector — typed service view', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: doc, loadError: null });
    useGraphStore.setState({ selectedNodeId: SERVICE });
  });

  it('shows identity and traits', () => {
    render(<Inspector />);

    expect(screen.getByText('App\\Services\\OrderService')).toBeInTheDocument();
    expect(screen.getByText('Paginates')).toBeInTheDocument();
  });

  it('lists constructor dependencies with parameter names', () => {
    render(<Inspector />);

    expect(screen.getByText('$orders')).toBeInTheDocument();
    expect(screen.getByText('OrderRepository')).toBeInTheDocument();
  });

  it('renders resolved call sites under the method that makes them', () => {
    render(<Inspector />);

    expect(screen.getByText(/recent\(\): array/)).toBeInTheDocument();
    expect(screen.getByText(/OrderRepository::recent/)).toBeInTheDocument();
  });

  it('names the interface a bound service is resolved by', () => {
    useGraphStore.setState({ selectedNodeId: BOUND });
    render(<Inspector />);

    expect(screen.getByText('Bound to')).toBeInTheDocument();
    expect(screen.getAllByText('ReportServiceInterface').length).toBeGreaterThanOrEqual(1);
  });

  it('omits the binding row for an unbound service', () => {
    render(<Inspector />);

    expect(screen.queryByText('Bound to')).not.toBeInTheDocument();
  });

  it('marks an abstract service', () => {
    useGraphStore.setState({ selectedNodeId: ABSTRACT });
    render(<Inspector />);

    expect(screen.getByText('Abstract')).toBeInTheDocument();
  });

  it('does not fall through to the controller view', () => {
    // Service, repository and controller metadata all carry fqcn + methods +
    // dependencies, so a shape-based guard would match the wrong one. The
    // binding row only the service view renders proves dispatch used the type.
    useGraphStore.setState({ selectedNodeId: BOUND });
    render(<Inspector />);

    expect(screen.getByText('Bound to')).toBeInTheDocument();
  });
});
