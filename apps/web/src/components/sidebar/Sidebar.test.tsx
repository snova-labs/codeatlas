import { beforeEach, describe, expect, it } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

import { Sidebar } from './Sidebar';
import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { document, node } from '../../test-support/document';

const doc = document({
  nodes: [
    node('route::get::/orders', { label: 'GET /orders' }),
    node('route::get::/health', { label: 'GET /health' }),
    node('route::post::/orders', { label: 'POST /orders' }),
    node('controller::App\\Http\\Controllers\\OrderController'),
    node('controller::App\\Http\\Controllers\\HealthController'),
    node('controller::App\\Http\\Controllers\\AuditController'),
    node('middleware::auth'),
  ],
});

describe('Sidebar', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: doc, loadError: null });
    useGraphStore.setState({ selectedNodeId: null });
  });

  it('groups nodes by type with counts', () => {
    render(<Sidebar />);

    // The label is now correct in the DOM rather than lowercase text
    // that CSS capitalizes, and "middlewares" was never a word.
    expect(screen.getByText('Routes')).toBeInTheDocument();
    expect(screen.getByText('Controllers')).toBeInTheDocument();
    expect(screen.getByText('Middleware')).toBeInTheDocument();
    // 3 routes and 3 controllers
    expect(screen.getAllByText('3').length).toBeGreaterThanOrEqual(2);
  });

  it('lists route and controller labels', () => {
    render(<Sidebar />);

    expect(screen.getByText('GET /orders')).toBeInTheDocument();
    expect(screen.getByText('GET /health')).toBeInTheDocument();
    expect(screen.getByText('OrderController')).toBeInTheDocument();
  });

  it('filters nodes by search query', () => {
    render(<Sidebar />);

    fireEvent.change(screen.getByLabelText('Search nodes'), { target: { value: 'health' } });

    expect(screen.getByText('GET /health')).toBeInTheDocument();
    expect(screen.queryByText('GET /orders')).not.toBeInTheDocument();
  });

  it('selects a node on click', () => {
    render(<Sidebar />);

    fireEvent.click(screen.getByText('GET /orders'));

    expect(useGraphStore.getState().selectedNodeId).toBe('route::get::/orders');
  });

  it('collapses a section on header click', () => {
    render(<Sidebar />);

    fireEvent.click(screen.getByText('Routes'));

    expect(screen.queryByText('GET /orders')).not.toBeInTheDocument();
  });

  it('prompts to load when no document is present', () => {
    useAnalysisStore.setState({ document: null });
    render(<Sidebar />);

    expect(screen.getByText('Load an analysis to begin.')).toBeInTheDocument();
  });
});
