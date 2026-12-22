<?php

use Symfony\Component\Finder\Finder;

/*
| Le texte français sert de clé de traduction. Ces tests relisent le code : un texte
| ajouté sans sa traduction, ou une valeur « :nom » oubliée, fait échouer la suite.
*/

/** Textes entre guillemets simples ou doubles trouvés par un motif où QUOTED marque leur place. @return list<string> */
function quotedTexts(string $pattern, string $code): array
{
    $quoted = <<<'REGEX'
        (?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)")
        REGEX;
    preg_match_all('/'.str_replace('QUOTED', trim($quoted), $pattern).'/u', $code, $matches);

    return array_map(stripslashes(...), array_filter(array_merge(...array_slice($matches, 1))));
}

/** @return list<string> */
function interfaceTexts(): array
{
    // Phrases rangées dans un tableau, puis affichées par $t(…) : majuscule initiale ou lettre accentuée.
    $isSentence = fn (string $text) => preg_match('/^\p{Lu}(?:\p{Ll}{2}|[\p{Ll}\']* \p{L}{2})|[à-ÿÀ-Ý]/u', $text) === 1
        && ! in_array($text, ['Français', 'English', 'Content-Type', 'Accept', 'X-Requested-With'], true);
    $texts = [];

    foreach (Finder::create()->files()->in(resource_path('js'))->exclude(['routes', 'actions', 'wayfinder'])->name(['*.vue', '*.ts']) as $file) {
        // Sans les commentaires, qui contiennent des apostrophes.
        $code = preg_replace(['#/\*.*?\*/#s', '#(?<!:)//.*$#m', '/<!--.*?-->/s', '/<script[^>]*>/'], '', $file->getContents());
        $script = $file->getExtension() === 'vue' ? strstr($code, '<template>', true) ?: $code : $code;

        array_push($texts, ...quotedTexts('(?<![\w.])\$?t\(\s*QUOTED', $code));
        array_push($texts, ...quotedTexts('\$?tn\([^\'"]*?,\s*QUOTED\s*,\s*QUOTED', $code));
        array_push($texts, ...array_filter(quotedTexts('QUOTED', $script), $isSentence));
    }

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        $code = $file->getContents();
        array_push($texts, ...quotedTexts('(?<![\w>:])(?:__|trans_choice)\(\s*QUOTED', $code));

        // Libellés des énumérations et du journal, titres et textes des notifications.
        $pattern = preg_match('/Enums|ActivityLabels/', $file->getRelativePathname())
            ? '=> QUOTED'
            : '\b(?:title|body): (?:[^,\n]*? \? QUOTED : )?QUOTED';
        array_push($texts, ...array_filter(quotedTexts($pattern, $code), fn (string $t) => ! str_contains($t, '.dashboard')));
    }

    return array_values(array_unique(array_filter($texts, fn (string $t) => preg_match('/\p{L}{2}/u', $t) === 1)));
}

it('traduit tous les textes de l\'interface', function (string $locale) {
    $translations = json_decode(file_get_contents(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);

    expect(array_values(array_diff(interfaceTexts(), array_keys($translations))))->toBe([]);
})->with(['ar', 'en']);

it('garde les valeurs « :nom » dans chaque traduction', function (string $locale) {
    $translations = json_decode(file_get_contents(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);
    $values = function (string $text): array {
        preg_match_all('/:[a-z]+/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    };

    foreach ($translations as $french => $translated) {
        expect($values($translated))->toBe($values($french), "« {$french} » ({$locale})");
    }
})->with(['ar', 'en']);
