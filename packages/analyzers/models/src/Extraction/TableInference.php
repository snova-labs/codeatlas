<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models\Extraction;

use CodeAtlas\Analyzers\Models\Enums\TableSource;

/**
 * Works out which database table a model maps to, and records whether
 * that was read or derived.
 *
 * Laravel computes an undeclared table name at runtime as
 * `Str::snake(Str::pluralStudly(class_basename($model)))`, which runs
 * the class name through Doctrine's inflector. CodeAtlas never executes
 * application code, so it cannot call that inflector and has to
 * reproduce the convention itself.
 *
 * That reproduction is approximate. English pluralization has a long
 * tail — `roof` is `roofs` but `leaf` is `leaves`; `photo` is `photos`
 * but `potato` is `potatoes` — and no static rule set gets all of it.
 * The rules below cover the irregulars and endings that occur in
 * practice; everything else falls through to a trailing `s`.
 *
 * Rather than hide that, every derived name is reported as
 * TableSource::Convention, so a consumer can tell a guess from a
 * declaration and a reviewer knows which names to check. A model whose
 * table matters exactly should declare `$table`, and CodeAtlas will then
 * report it as declared.
 */
final class TableInference
{
    /**
     * Words whose plural is not formed by any rule.
     *
     * @var array<string, string>
     */
    private const IRREGULAR = [
        'person' => 'people',
        'man' => 'men',
        'woman' => 'women',
        'child' => 'children',
        'tooth' => 'teeth',
        'foot' => 'feet',
        'mouse' => 'mice',
        'goose' => 'geese',
        'ox' => 'oxen',
        'datum' => 'data',
        'medium' => 'media',
        'criterion' => 'criteria',
        'analysis' => 'analyses',
        'status' => 'statuses',
    ];

    /**
     * Words that are already their own plural.
     *
     * @var list<string>
     */
    private const UNCOUNTABLE = [
        'equipment', 'information', 'rice', 'money', 'species', 'series',
        'fish', 'sheep', 'deer', 'news', 'audio', 'staff', 'traffic',
    ];

    /**
     * Endings taking `-es` rather than a bare `-s`.
     *
     * @var list<string>
     */
    private const SIBILANT_ENDINGS = ['s', 'x', 'z', 'ch', 'sh'];

    /**
     * The table name for a model, with its provenance.
     *
     * @param string|null $declared The value of `protected $table`, if declared
     *
     * @return array{0: string, 1: TableSource}
     */
    public function infer(string $className, ?string $declared): array
    {
        if ($declared !== null && $declared !== '') {
            return [$declared, TableSource::Declared];
        }

        return [$this->conventionalName($className), TableSource::Convention];
    }

    /**
     * `OrderItem` → `order_items`: pluralize the final studly word, then
     * snake_case the whole thing. The order matters — Laravel pluralizes
     * before snake-casing, so `Category` becomes `Categories` and only
     * then `categories`.
     */
    public function conventionalName(string $className): string
    {
        $words = $this->studlyWords($className);

        if ($words === []) {
            return '';
        }

        $last = array_key_last($words);
        $words[$last] = $this->pluralize($words[$last]);

        return implode('_', array_map(strtolower(...), $words));
    }

    /**
     * Split a StudlyCase name into its words, keeping runs of capitals
     * together so `APIToken` yields `API` and `Token` rather than one
     * letter per word.
     *
     * @return list<string>
     */
    private function studlyWords(string $name): array
    {
        $matches = [];
        preg_match_all('/[A-Z]+(?![a-z])|[A-Z][a-z0-9]*|[a-z0-9]+/', $name, $matches);

        /** @var list<string> $words */
        $words = $matches[0];

        return $words;
    }

    /**
     * The English plural of one word, as far as static rules reach.
     */
    public function pluralize(string $word): string
    {
        $lower = strtolower($word);

        if (in_array($lower, self::UNCOUNTABLE, true)) {
            return $word;
        }

        if (isset(self::IRREGULAR[$lower])) {
            return self::IRREGULAR[$lower];
        }

        // Already plural by one of the obvious signs; pluralizing again
        // would give "statusses".
        if (str_ends_with($lower, 'ies') || str_ends_with($lower, 'ses')) {
            return $word;
        }

        foreach (self::SIBILANT_ENDINGS as $ending) {
            if (str_ends_with($lower, $ending)) {
                return $word . 'es';
            }
        }

        // Consonant + y → ies ("category"), vowel + y → s ("day").
        if (str_ends_with($lower, 'y') && strlen($lower) > 1) {
            $before = $lower[strlen($lower) - 2];

            if (!in_array($before, ['a', 'e', 'i', 'o', 'u'], true)) {
                return substr($word, 0, -1) . 'ies';
            }
        }

        // -fe and -lf take -ves ("knife", "shelf"). Bare -f is left
        // alone: "roofs" and "chiefs" are commoner than "rooves".
        if (str_ends_with($lower, 'fe')) {
            return substr($word, 0, -2) . 'ves';
        }

        if (str_ends_with($lower, 'lf')) {
            return substr($word, 0, -2) . 'lves';
        }

        return $word . 's';
    }
}
