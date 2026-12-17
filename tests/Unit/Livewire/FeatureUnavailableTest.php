<?php

use CXEngine\ExpertStatistics\Contracts\ChecksExpertStatisticsActivation;
use CXEngine\ExpertStatistics\Livewire\AgentMonitoring\QueueConnection;
use CXEngine\ExpertStatistics\Livewire\AgentMonitoring\RealtimeStatus;
use CXEngine\ExpertStatistics\Livewire\AgentMonitoring\StatusBreakdown;
use CXEngine\ExpertStatistics\Livewire\Configuration\ManagePbxSettings;
use CXEngine\ExpertStatistics\Tests\TestCase;
use Illuminate\Foundation\Auth\User as GenericUser;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

uses(TestCase::class);

/* A host whose live statuses / status breakdown / queue connection are not collected is told to contact its representative. */

beforeEach(function () {
    $this->app->instance(ChecksExpertStatisticsActivation::class, new class implements ChecksExpertStatisticsActivation
    {
        public function isActive(): bool
        {
            return true;
        }
    });

    $this->useHostComponentDoubles();
    Gate::before(fn () => true);
    $user = new GenericUser;
    $user->id = 1;
    $this->actingAs($user);
});

afterEach(function () {
    MockClient::destroyGlobal();
});

/** @param  array<string, mixed>  $payload */
function fakeAvailability(string $endpoint, array $payload, int $status = 200): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        $endpoint => MockResponse::make($payload, $status),
        '*' => MockResponse::make([], 200),
    ]);
}

$pages = [
    'realtime status' => [RealtimeStatus::class, '*/has-data-live', 'exists'],
    'status breakdown' => [StatusBreakdown::class, '*/has-data', 'exists'],
    'queue connection' => [QueueConnection::class, '*/has-data', 'queue_connection_exists'],
];

it('shows the contact message when the host has no data', function (string $page, string $endpoint, string $field) {
    fakeAvailability($endpoint, ['exists' => true, $field => false]);

    Livewire::test($page)
        ->assertOk()
        ->assertSee('This feature is not enabled for your PBX.')
        ->assertSee('Contact your sales representative')
        ->assertDontSeeHtml('wire:poll');
})->with($pages);

it('shows the contact message in French', function (string $page, string $endpoint, string $field) {
    app()->setLocale('fr');
    fakeAvailability($endpoint, [$field => false]);

    Livewire::test($page)->assertSee('Contactez votre conseiller commercial');
})->with($pages);

it('keeps the page when the host has the data', function (string $page, string $endpoint, string $field) {
    fakeAvailability($endpoint, ['exists' => false, $field => true]);

    Livewire::test($page)->assertOk()->assertDontSee('Contact your sales representative');
})->with($pages);

it('keeps the page when the availability is unknown', function (string $page, string $endpoint, string $field) {
    fakeAvailability($endpoint, ['message' => 'Server Error'], 500);
    Livewire::test($page)->assertOk()->assertDontSee('Contact your sales representative');
})->with($pages);

it('tells the wallboard settings when only aggregated data is available', function (bool $hasLive) {
    fakeAvailability('*/wallboard/has-data', ['has_data' => $hasLive]);

    $test = Livewire::test(ManagePbxSettings::class)->call('switchTab', 'wallboard')->assertOk();

    $hasLive
        ? $test->assertDontSee('Live data is not enabled for your PBX')
        : $test->assertSee('Live data is not enabled for your PBX')->assertSee('Contact your sales representative');
})->with(['no live feed' => false, 'live feed' => true]);
