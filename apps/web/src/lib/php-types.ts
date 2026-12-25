import type { ControllerMethod } from '../types/analysis';

/**
 * Rendering helpers for the PHP type strings the analyzers emit.
 * Kept out of the component files so they can be shared without
 * breaking fast refresh.
 */

/** Drop the namespace from each union member: `A\B\C|null` → `C|null`. */
export function shortType(type: string): string {
  return type
    .split('|')
    .map((part) => part.split('\\').pop() ?? part)
    .join('|');
}

/** Render a method as a readable signature: `show(Request $request, int $id): JsonResponse`. */
export function methodSignature(method: ControllerMethod): string {
  const params = method.parameters
    .map(
      (p) =>
        `${p.type === null ? 'mixed' : shortType(p.type)} $${p.name}${p.default === null ? '' : ` = ${p.default}`}`,
    )
    .join(', ');
  const ret = method.return_type === null ? '' : `: ${shortType(method.return_type)}`;

  return `${method.name}(${params})${ret}`;
}
