<?php

use CXEngine\ExpertStatistics\Support\PbxDataProcessor;

it('groups inbound records by day and by hour', function () {
    $records = [
        ['hour' => '2026-01-01 08:00:00', 'inbound_calls' => 5, 'answered_inbound_calls' => 4, 'abandoned_within_preanswer' => 1, 'total_talking_duration_in_seconds' => 100, 'total_waiting_duration_in_seconds' => 20, 'ten_seconds_calls' => 1],
        ['hour' => '2026-01-01 09:00:00', 'inbound_calls' => 3, 'answered_inbound_calls' => 3, 'abandoned_within_preanswer' => 0, 'total_talking_duration_in_seconds' => 60, 'total_waiting_duration_in_seconds' => 10, 'ten_seconds_calls' => 0],
        ['hour' => '2026-01-02 08:00:00', 'inbound_calls' => 2, 'answered_inbound_calls' => 2, 'abandoned_within_preanswer' => 0, 'total_talking_duration_in_seconds' => 40, 'total_waiting_duration_in_seconds' => 5, 'ten_seconds_calls' => 0],
    ];

    $grouped = PbxDataProcessor::groupInboundByDayAndHour($records);

    expect($grouped['byDay'])->toHaveCount(2)
        ->and(collect($grouped['byDay'])->firstWhere('date', '2026-01-01')['inbound_calls'])->toBe(8)
        ->and(collect($grouped['byDay'])->firstWhere('date', '2026-01-02')['inbound_calls'])->toBe(2)
        ->and($grouped['byHour'])->toHaveCount(2)
        ->and(collect($grouped['byHour'])->firstWhere('hour', '08:00')['inbound_calls'])->toBe(7);
});

it('calculates inbound KPIs from grouped hourly data', function () {
    $grouped = [
        'byHour' => [
            ['hour' => '08:00', 'inbound_calls' => 10, 'answered_inbound_calls' => 8, 'abandoned_within_preanswer' => 1, 'total_waiting_duration_in_seconds' => 80, 'total_talking_duration_in_seconds' => 500, 'ten_seconds_calls' => 2],
            ['hour' => '09:00', 'inbound_calls' => 5, 'answered_inbound_calls' => 5, 'abandoned_within_preanswer' => 0, 'total_waiting_duration_in_seconds' => 20, 'total_talking_duration_in_seconds' => 300, 'ten_seconds_calls' => 0],
        ],
    ];

    $kpis = PbxDataProcessor::calcInboundKpis($grouped);

    expect($kpis['totalCalls'])->toBe(15)
        ->and($kpis['totalAnswered'])->toBe(13)
        ->and($kpis['lostCalls'])->toBe(1)
        ->and($kpis['avgWaitSeconds'])->toBe(round(100 / 13, 1))
        ->and($kpis['mostCallsHour'])->toBe('08:00')
        ->and($kpis['bestAnsweredRate'])->toBe(100.0);
});

it('calculates outbound KPIs from grouped hourly data', function () {
    $grouped = [
        'byHour' => [
            ['hour' => '08:00', 'outbound_calls' => 4, 'answered_outbound_calls' => 2, 'total_talking_duration_in_seconds' => 100],
            ['hour' => '09:00', 'outbound_calls' => 6, 'answered_outbound_calls' => 6, 'total_talking_duration_in_seconds' => 200],
        ],
    ];

    $kpis = PbxDataProcessor::calcOutboundKpis($grouped);

    expect($kpis['totalCalls'])->toBe(10)
        ->and($kpis['totalAnswered'])->toBe(8)
        ->and($kpis['lostCalls'])->toBe(2)
        ->and($kpis['bestAnsweredRate'])->toBe(100.0)
        ->and($kpis['mostCallsHour'])->toBe('09:00');
});

it('builds a gap-filled answered/unanswered chart by day', function () {
    $byDay = [
        ['date' => '2026-01-01', 'inbound_calls' => 10, 'answered_inbound_calls' => 7, 'abandoned_within_preanswer' => 1],
    ];

    $chart = PbxDataProcessor::buildAnsweredChartByDay($byDay, '2026-01-01', '2026-01-03');

    expect($chart['categories'])->toBe(['2026-01-01', '2026-01-02', '2026-01-03'])
        ->and($chart['series'][0]['data'])->toBe([7, 0, 0])
        ->and($chart['series'][1]['data'])->toBe([2, 0, 0]);
});

it('builds the top-10 users chart sorted by total calls', function () {
    $users = [
        ['display_name' => 'Alice', 'total_calls' => 5, 'inbound_calls' => 2, 'outbound_calls' => 2, 'internal_calls_made' => 1, 'internal_calls_received' => 0],
        ['display_name' => 'Bob', 'total_calls' => 20, 'inbound_calls' => 10, 'outbound_calls' => 8, 'internal_calls_made' => 1, 'internal_calls_received' => 1],
    ];

    $chart = PbxDataProcessor::buildTopUsersChart($users);

    expect($chart['labels'])->toBe(['Bob', 'Alice'])
        ->and($chart['series'][0]['data'])->toBe([10, 2])
        ->and($chart['series'][2]['data'])->toBe([2, 1]);
});

it('builds the outbound calls per user chart, busiest users first', function () {
    $chart = PbxDataProcessor::buildOutboundByUserChart([
        ['user' => '101-Alice', 'outbound_calls' => 2, 'outbound_answered' => 1, 'outbound_unanswered' => 1],
        ['user' => '102-Bob', 'outbound_calls' => 5, 'outbound_answered' => 4, 'outbound_unanswered' => 1],
        ['user' => '103-Carol', 'outbound_calls' => 0, 'outbound_answered' => 0, 'outbound_unanswered' => 0],
    ]);

    expect($chart['categories'])->toBe(['102-Bob', '101-Alice', '103-Carol'])
        ->and($chart['series'])->toBe([
            ['name' => 'Answered', 'data' => [4, 1, 0]],
            ['name' => 'Unanswered', 'data' => [1, 1, 0]],
        ]);
});

it('parses unique-calls-period totals per call direction', function () {
    $data = [
        ['call_way' => 'inbound', 'unique_calls' => 3, 'total_duration_seconds' => 90],
        ['call_way' => 'inbound', 'unique_calls' => 2, 'total_duration_seconds' => 30],
        ['call_way' => 'outbound', 'unique_calls' => 5, 'total_duration_seconds' => 200],
        ['call_way' => 'unknown', 'unique_calls' => 99, 'total_duration_seconds' => 999],
    ];

    $totals = PbxDataProcessor::parsePbxTotals($data);

    expect($totals['inbound'])->toBe(['calls' => 5, 'duration' => 120])
        ->and($totals['outbound'])->toBe(['calls' => 5, 'duration' => 200])
        ->and($totals['internal'])->toBe(['calls' => 0, 'duration' => 0]);
});

it('calculates current vs previous month trend KPIs', function () {
    $currentMonth = now()->format('Y-m-01');
    $previousMonth = now()->subMonth()->format('Y-m-01');

    $trendData = [
        ['month' => $previousMonth, 'inbound_calls' => 100, 'answered_inbound_calls' => 50, 'avg_waiting_duration_in_seconds' => 20],
        ['month' => $currentMonth, 'inbound_calls' => 150, 'answered_inbound_calls' => 120, 'avg_waiting_duration_in_seconds' => 10],
    ];

    $trends = PbxDataProcessor::calcTrends($trendData);

    expect($trends['totalCalls'])->toBe(150)
        ->and($trends['prevTotalCalls'])->toBe(100)
        ->and($trends['carCalls'])->toBe(80.0)
        ->and($trends['totalTrend'])->toBe(50.0)
        ->and($trends['waitTimeTrend'])->toBe(-50.0);
});

it('formats seconds to hour/minute and minute/second strings', function () {
    expect(PbxDataProcessor::formatSecsToHourMin(0))->toBe('0min')
        ->and(PbxDataProcessor::formatSecsToHourMin(90))->toBe('1min')
        ->and(PbxDataProcessor::formatSecsToHourMin(3660))->toBe('1h 1min')
        ->and(PbxDataProcessor::formatSecsToHourMin(7200))->toBe('2h')
        ->and(PbxDataProcessor::formatSecsToMinSec(0))->toBe('0:00')
        ->and(PbxDataProcessor::formatSecsToMinSec(65))->toBe('1:05');
});

it('generates an inclusive date range', function () {
    $dates = PbxDataProcessor::generateDateRange('2026-01-01', '2026-01-03');

    expect($dates)->toHaveCount(3)
        ->and($dates[0]->format('Y-m-d'))->toBe('2026-01-01')
        ->and($dates[2]->format('Y-m-d'))->toBe('2026-01-03');
});

it('builds a deduplicated flow preview from consecutive ping segments', function () {
    $flow = [
        ['segment_type' => 'ring', 'to_dn' => '100', 'to_type' => 'extension'],
        ['segment_type' => 'ping', 'to_dn' => '100', 'to_type' => 'extension', 'to_name' => 'Alice', 'duration' => 5, 'answered' => false],
        ['segment_type' => 'ping', 'to_dn' => '100', 'to_type' => 'extension', 'to_name' => 'Alice', 'duration' => 3, 'answered' => true],
        ['segment_type' => 'ping', 'to_dn' => '200', 'to_type' => 'extension', 'to_name' => 'Bob', 'duration' => 2, 'answered' => false],
    ];

    $preview = PbxDataProcessor::buildFlowPreview($flow);

    expect($preview)->toHaveCount(2)
        ->and($preview[0]['to_dn'])->toBe('100')
        ->and($preview[0]['count'])->toBe(2)
        ->and($preview[0]['total_secs'])->toBe(8)
        ->and($preview[0]['answered'])->toBeTrue()
        ->and($preview[1]['to_dn'])->toBe('200')
        ->and($preview[1]['count'])->toBe(1);
});

it('marks a ping preview step as answered from answered_at even when its answered flag is false', function () {
    $flow = [
        ['segment_type' => 'ping', 'to_dn' => '821', 'to_type' => 'call_flow', 'duration' => 3, 'answered_at' => null, 'answered' => false],
        ['segment_type' => 'pong', 'to_dn' => '004', 'to_type' => 'extension', 'duration' => 5, 'answered_at' => '2026-08-31 14:03:26', 'answered' => true],
        ['segment_type' => 'ping', 'to_dn' => '004', 'to_type' => 'extension', 'duration' => 8, 'answered_at' => '2026-08-31 14:03:26', 'answered' => false],
    ];

    $preview = PbxDataProcessor::buildFlowPreview($flow);

    expect($preview)->toHaveCount(2)
        ->and($preview[0]['answered'])->toBeFalse()
        ->and($preview[1]['to_dn'])->toBe('004')
        ->and($preview[1]['answered'])->toBeTrue();
});

it('resolves call-flow segment labels to translation keys', function () {
    expect(PbxDataProcessor::getSegmentLabel('ring', true))->toBe('expert-statistics::pbx.expert_statistics.cfa_segment_talk')
        ->and(PbxDataProcessor::getSegmentLabel('ring', false))->toBe('expert-statistics::pbx.expert_statistics.cfa_segment_ring')
        ->and(PbxDataProcessor::getSegmentLabel('pong', false))->toBe('expert-statistics::pbx.expert_statistics.cfa_segment_missed')
        ->and(PbxDataProcessor::getSegmentLabel('custom_type', false))->toBe('Custom_type')
        ->and(PbxDataProcessor::getSegmentLabel('', false))->toBe('expert-statistics::pbx.expert_statistics.cfa_segment_transit');
});

it('resolves call-flow step names from the pbx map', function () {
    $pbxMap = [
        'extensions' => ['100' => 'Alice'],
        'call_queues' => ['200' => ['name' => 'Support']],
    ];

    expect(PbxDataProcessor::resolveStepName('100', 'extension', null, $pbxMap))->toBe('Alice (100)')
        ->and(PbxDataProcessor::resolveStepName('999', 'extension', null, $pbxMap))->toBe('999')
        ->and(PbxDataProcessor::resolveStepName('200', 'queue', null, $pbxMap))->toBe('Support (200)')
        ->and(PbxDataProcessor::resolveStepName('100', 'extension', 'Explicit Name', $pbxMap))->toBe('Explicit Name')
        ->and(PbxDataProcessor::resolveStepName('', 'unknown', null, $pbxMap))->toBe('—');
});

it('resolves "DN — Name" display names from the pbx map', function () {
    $pbxMap = [
        'extensions' => ['100' => 'Alice'],
        'call_queues' => ['200' => ['name' => 'Support']],
    ];

    expect(PbxDataProcessor::resolveDisplayName('100', 'extension', $pbxMap))->toBe('100 — Alice')
        ->and(PbxDataProcessor::resolveDisplayName('200', 'queue', $pbxMap))->toBe('200 — Support')
        ->and(PbxDataProcessor::resolveDisplayName('999', 'extension', $pbxMap))->toBe('999');
});

it('formats the duration between two timestamps', function () {
    expect(PbxDataProcessor::formatDuration('2026-01-01 10:00:00', '2026-01-01 10:00:45'))->toBe('45s')
        ->and(PbxDataProcessor::formatDuration('2026-01-01 10:00:00', '2026-01-01 10:02:05'))->toBe('2m 5s')
        ->and(PbxDataProcessor::formatDuration('2026-01-01 10:00:00', 'not-a-date'))->toBe('0s');
});

it('formats a second count in short form', function () {
    expect(PbxDataProcessor::formatSecondsShort(45))->toBe('45s')
        ->and(PbxDataProcessor::formatSecondsShort(65))->toBe('1m 5s')
        ->and(PbxDataProcessor::formatSecondsShort(0))->toBe('0s');
});

it('categorizes realtime agent-status rows into online/away/unavailable counts', function () {
    $agentData = [
        ['user_dn' => '100', 'registration_status' => ['pbx_registered' => true], 'current_status' => ['code' => 0]],
        ['user_dn' => '101', 'registration_status' => ['pbx_registered' => true], 'current_status' => ['code' => 4]],
        ['user_dn' => '102', 'registration_status' => ['pbx_registered' => true], 'current_status' => ['code' => 2]],
        ['user_dn' => '103', 'registration_status' => ['pbx_registered' => false], 'current_status' => ['code' => -1]],
    ];

    $counts = PbxDataProcessor::agentMonitoringTotalCounts($agentData);

    expect($counts)->toBe(['online' => 1, 'away' => 1, 'unavailable' => 2, 'total' => 4]);
});

it('builds realtime-status threshold alerts, skipping dismissed ones', function () {
    $agentData = [
        [
            'user_dn' => '100',
            'registration_status' => ['pbx_registered' => true, 'duration' => ['minutes' => 601, 'formatted' => '10h 1m']],
            'current_status' => ['code' => 0, 'name' => 'Available'],
            'status_duration' => ['minutes' => 5, 'formatted' => '5m'],
        ],
        [
            'user_dn' => '101',
            'registration_status' => ['pbx_registered' => false, 'duration' => ['minutes' => 961, 'formatted' => '16h 1m']],
            'current_status' => ['code' => -1, 'name' => ''],
            'status_duration' => ['minutes' => 0, 'formatted' => '0m'],
        ],
    ];

    $alerts = PbxDataProcessor::agentMonitoringAlerts($agentData, ['100' => 'Alice'], [], 'Unknown');

    expect($alerts)->toHaveCount(2)
        ->and($alerts[0]['id'])->toBe('connect-100')
        ->and($alerts[0]['messageParams'])->toBe(['agent' => '100 — Alice', 'duration' => '10h 1m'])
        ->and($alerts[1]['id'])->toBe('disconnect-101')
        ->and($alerts[1]['severity'])->toBe('high')
        ->and($alerts[1]['messageParams']['agent'])->toBe('101 — Unknown');

    $filtered = PbxDataProcessor::agentMonitoringAlerts($agentData, ['100' => 'Alice'], ['connect-100'], 'Unknown');

    expect($filtered)->toHaveCount(1)
        ->and($filtered[0]['id'])->toBe('disconnect-101');
});

it('groups agent-monitoring rows by agent DN, summing minutes per key', function () {
    $rows = [
        ['user_dn' => '100', 'queue_dn' => '800', 'connected_seconds' => 600],
        ['user_dn' => '100', 'queue_dn' => '801', 'connected_seconds' => 120],
        ['user_dn' => '101', 'queue_dn' => '800', 'connected_seconds' => 1800],
    ];

    $minutesResolver = fn (array $row): int => (int) round($row['connected_seconds'] / 60);

    $grouped = PbxDataProcessor::agentMonitoringGroupByAgent($rows, 'user_dn', 'queue_dn', $minutesResolver);

    expect($grouped)->toHaveCount(2)
        ->and($grouped[0]['user_dn'])->toBe('101')
        ->and($grouped[0]['total_minutes'])->toBe(30)
        ->and($grouped[1]['user_dn'])->toBe('100')
        ->and($grouped[1]['total_minutes'])->toBe(12)
        ->and($grouped[1]['items'][0])->toBe(['key' => '800', 'minutes' => 10]);
});

it('aggregates agent-monitoring rows by key, summing minutes', function () {
    $rows = [
        ['queue_dn' => '800', 'connected_seconds' => 600],
        ['queue_dn' => '801', 'connected_seconds' => 60],
        ['queue_dn' => '800', 'connected_seconds' => 120],
    ];

    $items = PbxDataProcessor::agentMonitoringAggregateByKey($rows, 'queue_dn', fn (array $row): int => (int) round($row['connected_seconds'] / 60));

    expect($items)->toBe([
        ['key' => '800', 'minutes' => 12],
        ['key' => '801', 'minutes' => 1],
    ]);
});

it('groups agent-monitoring rows by date, summing minutes per key', function () {
    $rows = [
        ['report_date' => '2026-01-02', 'queue_dn' => '800', 'connected_seconds' => 60],
        ['report_date' => '2026-01-01', 'queue_dn' => '800', 'connected_seconds' => 120],
        ['report_date' => '2026-01-01', 'queue_dn' => '801', 'connected_seconds' => 60],
        ['report_date' => '', 'queue_dn' => '800', 'connected_seconds' => 999],
    ];

    $buckets = PbxDataProcessor::agentMonitoringGroupByDate($rows, 'report_date', 'queue_dn', fn (array $row): int => (int) round($row['connected_seconds'] / 60));

    expect($buckets)->toHaveCount(2)
        ->and($buckets[0]['label'])->toBe('01/01')
        ->and($buckets[0]['items'])->toBe([['key' => '800', 'minutes' => 2], ['key' => '801', 'minutes' => 1]])
        ->and($buckets[1]['label'])->toBe('02/01')
        ->and($buckets[1]['items'])->toBe([['key' => '800', 'minutes' => 1]]);
});

it('pivots buckets into ApexCharts-ready stacked series', function () {
    $buckets = [
        ['label' => 'Alice', 'items' => [['key' => '800', 'minutes' => 10], ['key' => '801', 'minutes' => 5]]],
        ['label' => 'Bob', 'items' => [['key' => '800', 'minutes' => 3]]],
    ];

    $series = PbxDataProcessor::agentMonitoringBuildStackedSeries(
        $buckets,
        fn (string $key): string => "Queue {$key}",
        fn (string $key): string => $key === '800' ? '#111' : '#222',
    );

    expect($series['categories'])->toBe(['Alice', 'Bob'])
        ->and($series['series'])->toHaveCount(2)
        ->and($series['series'][0])->toBe(['name' => 'Queue 800', 'data' => [10, 3], 'color' => '#111'])
        ->and($series['series'][1])->toBe(['name' => 'Queue 801', 'data' => [5, 0], 'color' => '#222']);
});

it('builds an ApexCharts heatmap series from agent groups', function () {
    $agentGroups = [
        ['user_dn' => '100', 'items' => [['key' => '800', 'minutes' => 10]], 'total_minutes' => 10],
        ['user_dn' => '101', 'items' => [], 'total_minutes' => 0],
    ];

    $series = PbxDataProcessor::agentMonitoringBuildHeatmapSeries(
        $agentGroups,
        ['800', '801'],
        fn (string $dn): string => "Agent {$dn}",
        fn (string $key): string => "Queue {$key}",
    );

    expect($series)->toHaveCount(2)
        ->and($series[0]['name'])->toBe('Agent 100')
        ->and($series[0]['data'])->toBe([['x' => 'Queue 800', 'y' => 10], ['x' => 'Queue 801', 'y' => 0]])
        ->and($series[1]['data'][0]['y'])->toBe(0);
});

it('collects distinct sorted key values from raw rows', function () {
    $rows = [
        ['queue_dn' => '801'],
        ['queue_dn' => '800'],
        ['queue_dn' => '801'],
    ];

    expect(PbxDataProcessor::agentMonitoringDistinctKeys($rows, 'queue_dn'))->toBe(['800', '801']);
});

it('flattens nested daily-activity rows into flat date/status rows', function () {
    $dailyActivityAgents = [
        [
            'user_dn' => '100',
            'daily_activity' => [
                ['date' => '2026-01-01', 'status_breakdown' => [['status' => 0, 'total_minutes' => 30], ['status' => 4, 'total_minutes' => 10]]],
                ['date' => '', 'status_breakdown' => [['status' => 0, 'total_minutes' => 999]]],
            ],
        ],
    ];

    $rows = PbxDataProcessor::flattenAgentMonitoringDailyActivity($dailyActivityAgents);

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toBe(['date' => '2026-01-01', 'user_dn' => '100', 'status' => '0', 'total_minutes' => 30])
        ->and($rows[1]['status'])->toBe('4');
});

/**
 * A call answered by an extension, then transferred to a queue where nobody answered
 * (the caller hung up while waiting).
 *
 * @return array<string, mixed>
 */
function answeredThenTransferredToQueueCall(): array
{
    return [
        'direction' => 'inbound',
        'caller' => '0563022929',
        'did' => '0237918911',
        'flow' => [
            ['segment_type' => 'ping', 'from_type' => 'world', 'from_dn' => '0563022929', 'to_type' => 'world', 'to_dn' => '0237918911', 'duration' => 1, 'answered_at' => null],
            ['segment_type' => 'ping', 'from_type' => 'world', 'from_dn' => '0237918911', 'to_type' => 'extension', 'to_dn' => '101', 'to_name' => 'VIALLIS Veronika', 'duration' => 44, 'answered_at' => '2026-11-17 09:51:50'],
            ['segment_type' => 'pong', 'from_type' => 'world', 'from_dn' => '0237918911', 'to_type' => 'extension', 'to_dn' => '101', 'to_name' => 'VIALLIS Veronika', 'duration' => 16, 'answered_at' => '2026-11-17 09:51:50', 'answered' => true],
            ['segment_type' => 'ping', 'from_type' => 'extension', 'from_dn' => '101', 'to_type' => 'queue', 'to_dn' => '800', 'to_name' => 'PIECES_RECHANGES', 'duration' => 131, 'answered_at' => '2026-11-17 09:52:06'],
        ],
    ];
}

it('says who answered a call when no destination filter is set', function () {
    $outcome = PbxDataProcessor::callOutcome(answeredThenTransferredToQueueCall(), []);

    expect($outcome['answered'])->toBeTrue()
        ->and($outcome['answered_by'])->toBe(['dn' => '101', 'name' => 'VIALLIS Veronika'])
        ->and($outcome['filter_answered'])->toBeNull();
});

it('judges the filtered queue on its own: a call answered by an extension before reaching it is unanswered by the queue', function () {
    $outcome = PbxDataProcessor::callOutcome(answeredThenTransferredToQueueCall(), ['destination_dn' => '800', 'destination_dn_type' => '4']);

    expect($outcome['filter_answered'])->toBeFalse()
        ->and($outcome['answered_by']['name'])->toBe('VIALLIS Veronika');
});

it('judges a filtered user by whether that extension answered', function () {
    $filters = ['destination_dn' => '101', 'destination_dn_type' => '0'];

    expect(PbxDataProcessor::callOutcome(answeredThenTransferredToQueueCall(), $filters)['filter_answered'])->toBeTrue()
        ->and(PbxDataProcessor::callOutcome(answeredThenTransferredToQueueCall(), ['destination_dn' => '102', 'destination_dn_type' => '0'])['filter_answered'])->toBeFalse();
});

it('uses the answered/unanswered filter verdict of the API for the filtered destination', function () {
    $filters = ['destination_dn' => '101', 'destination_dn_type' => '0', 'call_status' => 'unanswered'];

    expect(PbxDataProcessor::callOutcome(answeredThenTransferredToQueueCall(), $filters)['filter_answered'])->toBeFalse();
});

it('counts an outbound call answered by the external party', function () {
    $call = ['direction' => 'outbound', 'flow' => [
        ['segment_type' => 'ping', 'from_type' => 'extension', 'from_dn' => '101', 'to_type' => 'world', 'to_dn' => '0600000000', 'answered' => true, 'answered_at' => '2026-11-17 10:00:05'],
    ]];

    $outcome = PbxDataProcessor::callOutcome($call, ['destination_dn' => '800', 'destination_dn_type' => '4']);

    expect($outcome['answered_by']['dn'])->toBe('0600000000')
        ->and($outcome['filter_answered'])->toBeTrue();
});

it('labels timeline steps so only a person answering reads as answered', function () {
    $key = fn (string $k): string => 'expert-statistics::pbx.expert_statistics.'.$k;
    $step = fn (string $fromType, string $toType, ?string $answeredAt = null): array => ['from_type' => $fromType, 'to_type' => $toType, 'answered_at' => $answeredAt];

    // A call that went through the line, rang an extension, then the IVR, a queue and its voicemail.
    expect(PbxDataProcessor::describeStep($step('world', 'world'), 'inbound'))->toBe(['label' => $key('cfa_segment_incoming'), 'tone' => 'neutral'])
        ->and(PbxDataProcessor::describeStep($step('world', 'extension'), 'inbound'))->toBe(['label' => $key('cfa_segment_not_answered'), 'tone' => 'unanswered'])
        ->and(PbxDataProcessor::describeStep($step('world', 'extension', '2026-11-17 17:15:12'), 'inbound'))->toBe(['label' => $key('cfa_segment_talk'), 'tone' => 'answered'])
        ->and(PbxDataProcessor::describeStep($step('world', 'ivr', '2026-11-17 17:15:12'), 'inbound'))->toBe(['label' => $key('cfa_segment_ivr'), 'tone' => 'neutral'])
        ->and(PbxDataProcessor::describeStep($step('ivr', 'queue', '2026-11-17 17:15:32'), 'inbound'))->toBe(['label' => $key('cfa_segment_queue'), 'tone' => 'neutral'])
        ->and(PbxDataProcessor::describeStep($step('queue', 'voicemail', '2026-11-17 17:15:32'), 'inbound'))->toBe(['label' => $key('cfa_segment_voicemail'), 'tone' => 'voicemail'])
        ->and(PbxDataProcessor::describeStep($step('extension', 'world', '2026-11-17 17:15:32'), 'outbound'))->toBe(['label' => $key('cfa_segment_talk'), 'tone' => 'answered'])
        ->and(PbxDataProcessor::describeStep($step('extension', 'world'), 'outbound'))->toBe(['label' => $key('cfa_segment_not_answered'), 'tone' => 'unanswered']);
});

it('maps API step actions to translated notes and drops the ones the timeline arrow already shows', function () {
    expect(PbxDataProcessor::actionNoteKey("redirige l'utilisateur vers"))->toBeNull()
        ->and(PbxDataProcessor::actionNoteKey("a demarré l'appel"))->toBeNull()
        ->and(PbxDataProcessor::actionNoteKey("a laissé l'utilisateur patienter, puis l'a redirigé vers"))->toBeNull()
        ->and(PbxDataProcessor::actionNoteKey("a laissé le téléphone sonner et n'a pas répondu"))->toBe('expert-statistics::pbx.expert_statistics.cfa_action_rang_no_answer');
});

it('resolves the external party of a step from its dialled number', function () {
    $groups = [PbxDataProcessor::phoneKey('0170373170') => 'Suppliers'];
    $step = ['to_type' => 'world', 'to_dn' => '10001', 'to_name' => 'Destiny', 'to_number' => '0033170373170', 'to_contact_name' => null];

    expect(PbxDataProcessor::externalParty($step, $groups))->toBe(['number' => '0033170373170', 'name' => null, 'group' => 'Suppliers'])
        ->and(PbxDataProcessor::externalParty(['to_type' => 'world', 'to_dn' => '0612345678', 'to_name' => 'Networth'], []))
        ->toBe(['number' => '0612345678', 'name' => 'Networth', 'group' => null])
        ->and(PbxDataProcessor::externalParty(['to_type' => 'extension', 'to_dn' => '101'], $groups))->toBeNull();
});

it('matches phone numbers across national and international formats', function () {
    expect(PbxDataProcessor::phoneKey('0170373170'))->toBe(PbxDataProcessor::phoneKey('+33 1 70 37 31 70'))
        ->and(PbxDataProcessor::phoneKey('0033170373170'))->toBe('170373170')
        ->and(PbxDataProcessor::phoneKey('101'))->toBe('101')
        ->and(PbxDataProcessor::phoneKey('Anonymous'))->toBe('');
});
