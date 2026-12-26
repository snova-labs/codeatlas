/**
 * English plurals for node-type labels.
 *
 * The sidebar appended a bare "s", which reads as Factorys, Repositorys
 * and Policys. Eight analyzers are still to come and several of their
 * types end in -y, so the rule belongs in one place rather than in the
 * component that happened to need it first.
 *
 * Only the endings NodeType actually produces are handled; this is a
 * label helper, not an inflector.
 */

/** Types whose plural is not formed by a rule. */
const IRREGULAR: Record<string, string> = {
  // "middlewares" is wrong in Laravel's own vocabulary: middleware is
  // already the plural, and the docs use it that way throughout.
  middleware: 'Middleware',
  middleware_group: 'Middleware groups',
};

const VOWELS = new Set(['a', 'e', 'i', 'o', 'u']);

/**
 * The display label for a group of nodes of one type.
 *
 * `plural('factory')` is `Factories`; `plural('model_relationship')` is
 * `Model relationships`.
 */
export function plural(type: string): string {
  const irregular = IRREGULAR[type];

  if (irregular !== undefined) {
    return irregular;
  }

  const words = type.replaceAll('_', ' ');

  return capitalize(pluralize(words));
}

function pluralize(words: string): string {
  const last = words.at(-1) ?? '';
  const penultimate = words.at(-2) ?? '';

  // policy → policies, but journey → journeys: -y after a consonant only.
  if (last === 'y' && !VOWELS.has(penultimate)) {
    return `${words.slice(0, -1)}ies`;
  }

  // class → classes, dispatch → dispatches.
  if (last === 's' || last === 'x' || words.endsWith('ch') || words.endsWith('sh')) {
    return `${words}es`;
  }

  return `${words}s`;
}

function capitalize(words: string): string {
  return words.charAt(0).toUpperCase() + words.slice(1);
}
