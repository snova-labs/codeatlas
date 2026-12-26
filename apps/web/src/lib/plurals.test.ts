import { describe, expect, it } from 'vitest';

import { plural } from './plurals';
import { NODE_COLORS } from './node-colors';

describe('plural', () => {
  it('pluralizes a plain type', () => {
    expect(plural('route')).toBe('Routes');
    expect(plural('model')).toBe('Models');
  });

  it('pluralizes -y after a consonant with -ies', () => {
    // The bug this replaced: Factorys, Repositorys, Policys.
    expect(plural('factory')).toBe('Factories');
    expect(plural('repository')).toBe('Repositories');
    expect(plural('policy')).toBe('Policies');
  });

  it('keeps -y after a vowel', () => {
    expect(plural('relay')).toBe('Relays');
  });

  it('pluralizes a sibilant ending with -es', () => {
    expect(plural('class')).toBe('Classes');
    expect(plural('dispatch')).toBe('Dispatches');
  });

  it('reads underscores as words', () => {
    expect(plural('model_relationship')).toBe('Model relationships');
    expect(plural('controller_method')).toBe('Controller methods');
  });

  it('leaves middleware alone, since it is already plural', () => {
    // Laravel's own docs use it that way throughout.
    expect(plural('middleware')).toBe('Middleware');
    expect(plural('middleware_group')).toBe('Middleware groups');
  });

  it('gives every node type the UI knows a label that is not obviously wrong', () => {
    // Eight analyzers are still to come; each adds types here.
    for (const type of Object.keys(NODE_COLORS)) {
      const label = plural(type);

      expect(label).not.toMatch(/ys$/);
      expect(label).not.toContain('_');
      expect(label.charAt(0)).toBe(label.charAt(0).toUpperCase());
    }
  });
});
