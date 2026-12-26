import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';

import { Inspector } from './Inspector';
import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { document, edge, node } from '../../test-support/document';

const ROUTE = 'route::get::/orders';
const CONTROLLER = 'controller::App\\Http\\Controllers\\OrderController';
const SERVICE = 'service::App\\Services\\OrderService';

const doc = document({
  nodes: [
    node(ROUTE, {
      label: 'GET /orders',
      file: { path: 'routes/web.php', line_start: 8, line_end: null },
      metadata: {
        uri: '/orders',
        methods: ['GET'],
        name: 'orders.index',
        controller: 'App\\Http\\Controllers\\OrderController',
        action: 'index',
        is_closure: false,
        middleware: ['auth'],
        prefix: null,
        domain: null,
        where: {},
        parameters: [],
        line: 8,
      },
    }),
    node(CONTROLLER),
    node('middleware::auth'),
  ],
  edges: [
    edge(ROUTE, CONTROLLER, 'routes_to', { label: 'index' }),
    edge(ROUTE, 'middleware::auth', 'uses_middleware'),
    // Points at a node no analyzer emitted, so the Inspector must synthesize it.
    edge(CONTROLLER, SERVICE, 'depends_on', { label: 'orders' }),
  ],
});

describe('Inspector', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: doc, loadError: null });
    useGraphStore.setState({ selectedNodeId: null });
  });

  it('prompts when nothing is selected', () => {
    render(<Inspector />);
    expect(screen.getByText('Select a node to inspect it.')).toBeInTheDocument();
  });

  it('shows typed route details for a route node', () => {
    useGraphStore.setState({ selectedNodeId: ROUTE });
    render(<Inspector />);

    expect(screen.getByText('GET /orders')).toBeInTheDocument();
    expect(screen.getByText('/orders')).toBeInTheDocument();
    expect(screen.getByText('App\\Http\\Controllers\\OrderController')).toBeInTheDocument();
    expect(screen.getByText('auth')).toBeInTheDocument();
    expect(screen.getByText('routes/web.php')).toBeInTheDocument();
  });

  it('lists outgoing connections', () => {
    useGraphStore.setState({ selectedNodeId: ROUTE });
    render(<Inspector />);

    const connections = screen.getByLabelText('Connections');
    expect(connections.textContent).toContain(CONTROLLER);
    expect(connections.textContent).toContain('middleware::auth');
  });

  it('inspects synthesized placeholder nodes', () => {
    useGraphStore.setState({ selectedNodeId: SERVICE });
    render(<Inspector />);

    expect(screen.getByText('OrderService')).toBeInTheDocument();
    // incoming DependsOn edge from the controller that injects it
    const connections = screen.getByLabelText('Connections');
    expect(connections.textContent).toContain(CONTROLLER);
  });
});
