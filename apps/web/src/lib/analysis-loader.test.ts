import { describe, expect, it } from 'vitest';

import { parseAnalysisDocument } from './analysis-loader';
import { document, node } from '../test-support/document';
import fixtureRaw from '../fixtures/analysis.json?raw';

const raw = JSON.stringify(document({ nodes: [node('route::get::/orders')] }));

describe('parseAnalysisDocument', () => {
  it('parses a real backend-produced document', () => {
    // The demo fixture is genuine pipeline output, so it is the right input
    // for "does the loader accept what the backend emits?". Its *contents*
    // are asserted in fixtures/analysis.contract.test.ts, not here.
    const doc = parseAnalysisDocument(fixtureRaw);

    expect(doc.version).toBe('1.0.0');
    expect(doc.graph.nodes.length).toBeGreaterThan(0);
    expect(doc.graph.edges.length).toBeGreaterThan(0);
  });

  it('rejects invalid JSON', () => {
    expect(() => parseAnalysisDocument('{not json')).toThrow('not valid JSON');
  });

  it('rejects JSON that is not a CodeAtlas document', () => {
    expect(() => parseAnalysisDocument('{"foo": 1}')).toThrow('missing $schema');
  });

  it('rejects documents from an unsupported future major version', () => {
    const future = raw.replace('"version":"1.0.0"', '"version":"2.0.0"');
    expect(() => parseAnalysisDocument(future)).toThrow('Unsupported schema version');
  });

  it('accepts newer minor versions of the same major', () => {
    const minor = raw.replace('"version":"1.0.0"', '"version":"1.9.3"');
    expect(parseAnalysisDocument(minor).version).toBe('1.9.3');
  });
});
