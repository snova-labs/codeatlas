import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';

import { Inspector } from './Inspector';
import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { document, edge, node } from '../../test-support/document';

const CONTROLLER = 'controller::App\\Http\\Controllers\\OrderController';
const ROUTE = 'route::get::/orders';

const doc = document({
  nodes: [
    node(CONTROLLER, {
      metadata: {
        fqcn: 'App\\Http\\Controllers\\OrderController',
        name: 'OrderController',
        namespace: 'App\\Http\\Controllers',
        parent: 'App\\Http\\Controllers\\Controller',
        interfaces: [],
        traits: ['App\\Concerns\\Auditable', 'App\\Concerns\\HasApiResponse'],
        abstract: false,
        invokable: false,
        dependencies: [
          { fqcn: 'App\\Services\\OrderService', parameter: 'orderService', type: 'constructor' },
        ],
        methods: [
          {
            name: 'index',
            visibility: 'public',
            parameters: [
              {
                name: 'request',
                type: 'Illuminate\\Http\\Request',
                nullable: false,
                default: null,
              },
            ],
            return_type: 'Illuminate\\Http\\JsonResponse',
            attributes: ['App\\Attributes\\Middleware'],
            line_start: 20,
            line_end: 24,
          },
          {
            name: 'show',
            visibility: 'public',
            parameters: [
              {
                name: 'request',
                type: 'Illuminate\\Http\\Request',
                nullable: false,
                default: null,
              },
              { name: 'id', type: 'int', nullable: false, default: null },
              { name: 'format', type: '?string', nullable: true, default: "'json'" },
            ],
            return_type: 'Illuminate\\Http\\JsonResponse|string',
            attributes: [],
            line_start: 26,
            line_end: 30,
          },
          {
            name: 'guard',
            visibility: 'protected',
            parameters: [],
            return_type: 'void',
            attributes: [],
            line_start: 32,
            line_end: 34,
          },
        ],
      },
    }),
    node(ROUTE, { label: 'GET /orders' }),
    node('middleware::auth', {
      metadata: {
        alias: 'auth',
        fqcn: 'App\\Http\\Middleware\\Authenticate',
        parameters: [],
        groups: [],
        priority: null,
        global: false,
      },
    }),
  ],
  edges: [edge(ROUTE, 'middleware::auth', 'uses_middleware')],
});

describe('Inspector — typed controller view', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: doc, loadError: null });
    useGraphStore.setState({ selectedNodeId: CONTROLLER });
  });

  it('shows identity, hierarchy, and traits', () => {
    render(<Inspector />);

    expect(screen.getByText('App\\Http\\Controllers\\OrderController')).toBeInTheDocument();
    expect(screen.getByText('Controller')).toBeInTheDocument();
    expect(screen.getByText('Auditable, HasApiResponse')).toBeInTheDocument();
  });

  it('lists constructor dependencies with parameter names', () => {
    render(<Inspector />);

    expect(screen.getByText('$orderService')).toBeInTheDocument();
    expect(screen.getByText('OrderService')).toBeInTheDocument();
  });

  it('renders method signatures with visibility and short types', () => {
    render(<Inspector />);

    expect(screen.getByText(/index\(Request \$request\): JsonResponse/)).toBeInTheDocument();
    expect(
      screen.getByText(
        /show\(Request \$request, int \$id, \?string \$format = 'json'\): JsonResponse\|string/,
      ),
    ).toBeInTheDocument();
    expect(screen.getAllByText('public').length).toBeGreaterThanOrEqual(2);
    expect(screen.getByText('protected')).toBeInTheDocument();
  });

  it('shows PHP attributes on annotated methods', () => {
    render(<Inspector />);

    expect(screen.getByText(/#\[Middleware\]/)).toBeInTheDocument();
  });
});

describe('Inspector — typed middleware view', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: doc, loadError: null });
    useGraphStore.setState({ selectedNodeId: 'middleware::auth' });
  });

  it('shows alias, FQCN, and global flag', () => {
    render(<Inspector />);

    expect(screen.getAllByText('auth').length).toBeGreaterThanOrEqual(1);
    expect(screen.getByText('App\\Http\\Middleware\\Authenticate')).toBeInTheDocument();
    expect(screen.getByText('Global')).toBeInTheDocument();
    expect(screen.getByText('no')).toBeInTheDocument();
  });

  it('lists incoming route connections', () => {
    render(<Inspector />);

    const connections = screen.getByLabelText('Connections');
    expect(connections.textContent).toContain(ROUTE);
  });
});
