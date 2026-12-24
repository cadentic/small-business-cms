<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The vendor agreement people accept when they sign up (public/json/agreement.json).
 * Its version is a hash of the text, so each acceptance records exactly which text it was.
 */
final class Agreement
{
    /** Clause keys in the order they appear in the agreement. */
    public const CLAUSES = [
        'terminate' => 'Right to terminate', 'insurance' => 'Insurance', 'coverage' => 'Failure to maintain coverage',
        'advance' => 'Advance', 'failure' => 'Failure to perform', 'fees' => 'Fees', 'penalty' => 'Penalty',
        'represent' => 'Representations', 'idemnification' => 'Indemnification', 'confidentiality' => 'Confidentiality',
        'inspections' => 'Inspections', 'excuse' => 'Excused performance', 'vendor' => 'Vendor', 'waiver' => 'Waiver',
        'miscellaneous' => 'Miscellaneous', 'severability' => 'Severability', 'subcontract' => 'Subcontracting',
        'definition' => 'Definitions', 'nondisclosure' => 'Non-disclosure', 'use' => 'Use', 'permitted' => 'Permitted disclosure',
        'return' => 'Return of information', 'negotiation' => 'Negotiation', 'term' => 'Term', 'rights' => 'Rights',
        'future' => 'Future agreements', 'amendments' => 'Amendments', 'severance' => 'Severance', 'law' => 'Governing law',
        'general' => 'General',
    ];

    public static function raw(): array
    {
        return JsonStore::readArray(JsonStore::publicPath('agreement.json'));
    }

    public static function version(): string
    {
        return substr(hash('sha256', json_encode(self::raw())), 0, 16);
    }

    /** Clause text as plain text with line breaks. */
    public static function text(string $key): string
    {
        $value = (string) (self::raw()[$key] ?? '');

        return trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>#i', "\n", $value))));
    }

    public static function forScreen(): array
    {
        return [
            'version' => self::version(),
            'title' => 'Vendor agreement',
            'clauses' => collect(self::CLAUSES)->map(fn ($title, $key) => ['key' => $key, 'title' => $title, 'text' => self::text($key)])->filter(fn ($c) => $c['text'] !== '')->values(),
        ];
    }

    /** Builds the signed agreement PDF for an approved business and returns its path. */
    public static function pdf(array $account, ?array $project): string
    {
        $id = (int) $account['id'];
        $data = ['description' => (string) ($project['description'] ?? '')];
        foreach (array_keys(self::CLAUSES) as $key) {
            $data[$key] = self::text($key);
        }

        $acceptance = $account['acceptance'] ?? [];
        $data += [
            'name' => $account['name'],
            'address' => trim(implode(', ', array_filter([$account['street'] ?? null, $account['city'] ?? null, $account['country'] ?? null])).(($account['pin'] ?? null) ? ' - '.$account['pin'] : '')),
            'sign' => JsonStore::privatePath("businessregistration/signatures/{$id}.png"),
            'accepted_on' => isset($acceptance['accepted_at']) ? date('j M Y H:i T', strtotime($acceptance['accepted_at'])) : 'not recorded',
            'accepted_ip' => $acceptance['ip'] ?? 'not recorded',
            'agreement_version' => $acceptance['version'] ?? 'not recorded',
            'approved_on' => now()->format('j M Y'),
        ];

        $path = JsonStore::privatePath("businessregistration/{$id}.pdf");
        Pdf::loadView('pdfview', $data)->save($path);

        return $path;
    }
}
