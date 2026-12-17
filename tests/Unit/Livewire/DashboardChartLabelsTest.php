<?php

use CXEngine\ExpertStatistics\Livewire\Dashboard;
use CXEngine\ExpertStatistics\Tests\TestCase;
use Illuminate\Foundation\Auth\User as GenericUser;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

uses(TestCase::class);

beforeEach(function () {
    Blade::anonymousComponentPath(__DIR__.'/../../Doubles/views/filament', 'filament');
    MockClient::global([
        '*users-calls*' => MockResponse::make([[
            'display_name' => 'Jane', 'total_calls' => 6, 'inbound_calls' => 3, 'outbound_calls' => 2,
            'internal_calls_made' => 1, 'internal_calls_received' => 0,
        ]]),
        '*trend-monthly*' => MockResponse::make([['month' => '2026-11-01', 'inbound_calls' => 10, 'answered_inbound_calls' => 8]]),
        '*' => MockResponse::make([]),
    ]);

    $this->useHostComponentDoubles();
    Gate::before(fn () => true);
    $user = new GenericUser;
    $user->id = 1;
    $this->actingAs($user);
});

afterEach(function () {
    MockClient::destroyGlobal();
});

it('names every dashboard chart series in the user\'s language', function (string $locale, array $answered, array $ways, array $trend, string $wait) {
    app()->setLocale($locale);

    $page = Livewire::test(Dashboard::class)->assertOk();
    $names = fn (string $property): array => array_column($page->get($property)['series'], 'name');

    foreach (['inboundChartByHour', 'inboundChartByDay', 'outboundChartByHour', 'outboundChartByDay'] as $property) {
        expect($names($property))->toBe($answered);
    }

    expect($page->get('totalsChartData')['labels'])->toBe($ways)
        ->and($names('topUsersChartData'))->toBe($ways)
        ->and($names('answeredChart'))->toBe($trend)
        ->and($names('waitTimeChart'))->toBe([$wait]);
})->with([
    'fr' => ['fr', ['Répondus', 'Non répondus'], ['Appels reçus', 'Appels émis', 'Appels internes'], ['Total des appels', 'Répondus', 'Taux de réponse (%)'], "Temps d'attente moyen"],
    'en' => ['en', ['Answered', 'Unanswered'], ['Inbound calls', 'Outbound calls', 'Internal calls'], ['Total calls', 'Answered', 'Answer rate (%)'], 'Average wait time'],
]);
