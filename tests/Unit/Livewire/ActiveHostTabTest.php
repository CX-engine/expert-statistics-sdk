<?php

use CXEngine\ExpertStatistics\Contracts\ChecksExpertStatisticsActivation;
use CXEngine\ExpertStatistics\Contracts\ResolvesActivePbxHost;
use CXEngine\ExpertStatistics\Livewire\Configuration\ManagePbxSettings;
use CXEngine\ExpertStatistics\Tests\TestCase;
use Illuminate\Foundation\Auth\User as GenericUser;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

uses(TestCase::class);

beforeEach(function () {
    MockClient::global(['*' => MockResponse::make([], 200)]);

    $this->app->instance(ChecksExpertStatisticsActivation::class, new class implements ChecksExpertStatisticsActivation
    {
        public function isActive(): bool
        {
            return true;
        }
    });

    config()->set('expert-statistics-api.page_shell', false);
    Gate::before(fn (): bool => true);
    $this->actingAs(tap(new GenericUser, fn (GenericUser $user) => $user->id = 1));

    // The active host is not among the listed ones, e.g. it belongs to the
    // account the user switched away from.
    $this->resolver = new class implements ResolvesActivePbxHost
    {
        public string $active = 'other-account.on3cx.fr';

        public function getActiveHostName(): ?string
        {
            return $this->active;
        }

        public function getAvailableHosts(): array
        {
            return array_map(fn (string $name): array => [
                'name' => $name,
                'label' => $name,
                'active' => $name === $this->active,
            ], ['first.on3cx.fr', 'second.on3cx.fr']);
        }

        public function setActiveHost(string $hostName): void
        {
            $this->active = $hostName;
        }
    };

    $this->app->instance(ResolvesActivePbxHost::class, $this->resolver);
});

afterEach(fn () => MockClient::destroyGlobal());

it('shows a placeholder, not the first host, when no listed host is active', function () {
    Livewire::test(ManagePbxSettings::class)
        ->call('switchTab', 'active-host')
        ->assertSet('selectedActiveHostName', null)
        ->assertSeeHtml('<option value="">'.__('expert-statistics::pbx.config.activeHost.placeholder').'</option>');
});

it('saves the host picked over the placeholder', function () {
    Livewire::test(ManagePbxSettings::class)
        ->call('switchTab', 'active-host')
        ->set('selectedActiveHostName', 'first.on3cx.fr')
        ->call('selectActiveHost')
        ->assertSet('selectedActiveHostName', 'first.on3cx.fr')
        ->assertDontSeeHtml('<option value="">');

    expect($this->resolver->active)->toBe('first.on3cx.fr');
});
