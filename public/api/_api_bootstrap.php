<?php
/** Shared bootstrap for every api/*.php endpoint: auth + JSON header + range resolution. */
require_once __DIR__ . '/../../app/core/bootstrap.php';
header('Content-Type: application/json');

if (!Auth::check()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

/** Resolves ?range=quarter|month|week|year|today or explicit ?date_from&date_to into [start, end]. */
function apiRange(): array
{
    $range = queryValue('range', 'month');
    if (!empty(queryValue('date_from')) && !empty(queryValue('date_to'))) {
        return [queryValue('date_from'), queryValue('date_to')];
    }
    $map = [
        'today' => 'today',
        'week' => 'this_week',
        'month' => 'month',
        'quarter' => 'this_quarter',
        'q1' => 'q1',
        'q2' => 'q2',
        'q3' => 'q3',
        'q4' => 'q4',
        'year' => 'this_year',
    ];
    $resolvedFilter = $map[$range] ?? 'month';
    return resolveDateRange($resolvedFilter, null, null, resolveFilterYear(queryValue('year')), queryValue('month'));
}
