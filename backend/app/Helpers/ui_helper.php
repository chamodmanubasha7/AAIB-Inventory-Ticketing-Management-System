<?php

/** Small helpers for texts, dates and amounts. */

function can(string ...$permissions): bool
{
    return service('auth')->can(...$permissions);
}

function setting(string $key): string
{
    return service('settings')->get($key);
}

/** under_maintenance -> Under Maintenance */
function label(?string $value): string
{
    return ucwords(str_replace('_', ' ', (string) $value));
}

/** ['a_b'] -> ['a_b' => 'A B'] for select boxes */
function labels(array $values): array
{
    return array_combine($values, array_map('label', $values));
}

function is_date(?string $value): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', (string) $value);

    return $d && $d->format('Y-m-d') === $value;
}

function fmt_date(?string $value): string
{
    return $value ? date('d M Y', strtotime($value)) : '–';
}

function fmt_datetime(?string $value): string
{
    return $value ? date('d M Y, H:i', strtotime($value)) : '–';
}

function money(int|float|string|null $value): string
{
    return $value === null || $value === '' ? '–' : setting('currency') . ' ' . number_format((float) $value, 2);
}

/** "all branches" or the branch the figures are limited to */
function scope_name(): string
{
    $id = service('auth')->branchScope();

    return $id === null ? 'all branches' : (string) (db_connect()->table('branches')->select('name')->where('id', $id)->get()->getRow()->name ?? '–');
}

/** Statistic card. The page links it to the matching list when a path is given. */
function stat_card(string $label, int|string $value, string $icon, ?string $path = null, string $tone = ''): array
{
    return ['label' => $label, 'value' => $value, 'icon' => $icon, 'path' => $path, 'tone' => $tone];
}

/** Table cell with a link and a second line */
function cell(string $text, ?string $path = null, string $sub = ''): array
{
    return ['text' => $text, 'path' => $path, 'sub' => $sub];
}

/**
 * Figures of a chart; frontend/assets/js/charts.js draws them.
 *
 * Types: bar, hbar, line, doughnut (one series, at most six parts).
 * $basis says where the figures come from: measured, calculated or estimate.
 */
function chart(string $title, string $type, array $data, string $emptyText = 'Nothing recorded yet.', string $basis = '', string $note = ''): array
{
    return ['title' => $title, 'type' => $type, 'labels' => array_values($data['labels']), 'series' => array_map(static fn ($name, $values) => ['name' => (string) $name, 'values' => array_values($values)], array_keys($data['series']), $data['series']), 'empty' => $emptyText, 'basis' => $basis, 'note' => $note];
}
