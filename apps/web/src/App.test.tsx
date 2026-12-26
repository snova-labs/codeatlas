import { beforeEach, describe, expect, it } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

import App from './App';
import { useAnalysisStore } from './stores/analysisStore';
import { useUiStore } from './stores/uiStore';
import { document, node } from './test-support/document';

describe('App', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: null, loadError: null });
    useUiStore.setState({ chainHighlight: true });
  });

  it('renders the load screen before a document exists', () => {
    render(<App />);

    expect(screen.getByText('CodeAtlas')).toBeInTheDocument();
    expect(screen.getByText('Load an analysis')).toBeInTheDocument();
  });

  it('renders the three-panel workspace once a document loads', () => {
    useAnalysisStore.setState({
      document: document({ nodes: [node('route::get::/orders')] }),
    });
    render(<App />);

    expect(screen.getByLabelText('Node list')).toBeInTheDocument();
    expect(screen.getByTestId('graph-canvas')).toBeInTheDocument();
    expect(screen.getByLabelText('Inspector')).toBeInTheDocument();
    expect(screen.getByText(/demo\/test-app/)).toBeInTheDocument();
  });

  it('toggles chain highlighting from the header', () => {
    useAnalysisStore.setState({
      document: document({ nodes: [node('route::get::/orders')] }),
    });
    render(<App />);

    const toggle = screen.getByRole('button', { name: 'Chain highlight' });
    expect(toggle).toHaveAttribute('aria-pressed', 'true');

    fireEvent.click(toggle);

    expect(useUiStore.getState().chainHighlight).toBe(false);
    expect(toggle).toHaveAttribute('aria-pressed', 'false');
  });

  it('offers no chain toggle before a document is loaded', () => {
    render(<App />);

    expect(screen.queryByRole('button', { name: 'Chain highlight' })).not.toBeInTheDocument();
  });
});
