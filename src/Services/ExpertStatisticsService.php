<?php

namespace CXEngine\ExpertStatistics\Services;

use CXEngine\ExpertStatistics\Contracts\ResolvesActivePbxHost;
use CXEngine\ExpertStatistics\Exceptions\AiFeaturesNotActivatedException;
use CXEngine\ExpertStatistics\Exceptions\ConfigAuditNotAvailableException;
use CXEngine\ExpertStatistics\Exceptions\ConfigAuditFileRefusedException;
use CXEngine\ExpertStatistics\Exceptions\InvalidTrainingKeyException;
use CXEngine\ExpertStatistics\Exceptions\NoActivePbxHostException;
use CXEngine\ExpertStats\ExpertStatisticsConnector;
use Illuminate\Support\Facades\Cache;
use Saloon\Http\Response;

/**
 * Caching facade over the cx-engine/expert-stats-api-sdk-php StatsResource,
 * mirroring bluerocktelclients' App\Services\PbxApiService: one method per
 * report/KPI endpoint, response cached with the same TTLs. Unlike
 * PbxApiService, the active host is resolved via ResolvesActivePbxHost
 * instead of a session key, and there is no per-user token — the SDK
 * connector authenticates once as a shared service account.
 */
class ExpertStatisticsService
{
    /** Cache seconds of live data (realtime agent statuses). */
    public const REALTIME_TTL = 10;

    public function __construct(
        protected readonly ExpertStatisticsConnector $connector,
        protected readonly ResolvesActivePbxHost $hostResolver,
        protected readonly int $defaultTtl = 300,
    ) {}

    public function hostName(): string
    {
        return $this->hostResolver->getActiveHostName() ?? throw NoActivePbxHostException::make();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getUniqueCallsPeriod(array $query = []): array
    {
        return $this->remember('unique_calls', $query, fn (string $host): array => $this->connector
            ->stats()
            ->uniqueCallsPeriod($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getInboundCalls(string $type, array $query = [], bool $preAnswer = false): array
    {
        return $this->remember("inbound.{$type}.".($preAnswer ? '1' : '0'), $query, fn (string $host): array => $this->connector
            ->stats()
            ->inboundCalls($host, $type, $query, $preAnswer)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getOutboundCalls(array $query = []): array
    {
        return $this->remember('outbound', $query, fn (string $host): array => $this->connector
            ->stats()
            ->outboundCalls($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getUsersCalls(array $query = []): array
    {
        return $this->remember('users_calls', $query, fn (string $host): array => $this->connector
            ->stats()
            ->usersCalls($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getTrendMonthly(array $query = []): array
    {
        return $this->remember('trend_monthly', $query, fn (string $host): array => $this->connector
            ->stats()
            ->trendMonthly($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getKpi(string $type, string $granularity, array $query = []): array
    {
        return $this->remember("kpi.{$type}.{$granularity}", $query, fn (string $host): array => $this->connector
            ->stats()
            ->kpi($host, $type, $granularity, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getQueuesReport(array $query = []): array
    {
        return $this->remember('queues_report', $query, fn (string $host): array => $this->connector
            ->stats()
            ->queuesReport($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getUsersReport(array $query = []): array
    {
        return $this->remember('users_report', $query, fn (string $host): array => $this->connector
            ->stats()
            ->usersReport($host, $query)
            ->throw()
            ->json());
    }

    /**
     * External outbound calls per user - internal calls are never counted.
     *
     * @param  array<string, mixed>  $query
     * @return array{report: array<int, array<string, mixed>>, aggregated: array<string, mixed>}
     */
    public function getUsersOutboundReport(array $query = []): array
    {
        return $this->remember('users_outbound_report', $query, fn (string $host): array => $this->connector
            ->stats()
            ->usersOutboundReport($host, $query)
            ->throw()
            ->json());
    }

    /**
     * Hourly external outbound calls placed by users, in getOutboundCalls()'s
     * row shape.
     *
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getUsersOutboundCalls(array $query = []): array
    {
        return $this->remember('users_outbound_calls', $query, fn (string $host): array => $this->connector
            ->stats()
            ->usersOutboundCalls($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getStandardDashboard(array $query = []): array
    {
        return $this->remember('standard_dashboard', $query, fn (string $host): array => $this->connector
            ->stats()
            ->standardDashboard($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getCallersReport(array $query = []): array
    {
        return $this->remember('callers_report', $query, fn (string $host): array => $this->connector
            ->stats()
            ->callersReport($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getDidReport(array $query = []): array
    {
        return $this->remember('did_report', $query, fn (string $host): array => $this->connector
            ->stats()
            ->didReport($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function searchCallerNumbers(string $search): array
    {
        $host = $this->hostName();

        return $this->connector->stats()->searchCallerNumbers($host, $search)->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function getMap(): array
    {
        return $this->remember('map', [], fn (string $host): array => $this->connector
            ->stats()
            ->map($host)
            ->throw()
            ->json());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getResourceGroups(): array
    {
        return $this->remember('resource_groups', [], fn (string $host): array => $this->connector
            ->stats()
            ->resourceGroups($host)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getOrigin(string $type, array $query = [], bool $top = false): array
    {
        return $this->remember('origin.'.($top ? 'top.' : '').$type, $query, fn (string $host): array => $this->connector
            ->stats()
            ->origin($host, $type, $query, $top)
            ->throw()
            ->json());
    }

    // --- Report Table Configs ---
    // Not host-scoped by the backend (scoped by the XP-Stats customer
    // identifier instead) - the active host is still resolved here for
    // consistency with every other method in this class. getPublicWallboard()
    // below is the one deliberate exception to that rule.

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getReportTableConfigs(): array
    {
        return $this->remember('report_table_configs', [], fn (): array => $this->connector
            ->reportTableConfig()
            ->index()
            ->throw()
            ->json());
    }

    /**
     * @return array<string, mixed>
     */
    public function getReportTableConfig(string $customer): array
    {
        return $this->remember('report_table_config.'.$customer, [], fn (): array => $this->connector
            ->reportTableConfig()
            ->show($customer)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createReportTableConfig(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->reportTableConfig()->store($data)->throw()->json();

        $this->forget($host, 'report_table_configs');

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateReportTableConfig(string $customer, array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->reportTableConfig()->update($customer, $data)->throw()->json();

        $this->forget($host, 'report_table_configs');
        $this->forget($host, 'report_table_config.'.$customer);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteReportTableConfig(int $id): array
    {
        $host = $this->hostName();

        $result = $this->connector->reportTableConfig()->delete($id)->throw()->json();

        $this->forget($host, 'report_table_configs');

        return $result;
    }

    // --- Agent Configuration ---

    /**
     * @return array<string, mixed>
     */
    public function getAgentConfiguration(): array
    {
        return $this->remember('agent_configuration', [], fn (string $host): array => $this->connector
            ->agentConfiguration()
            ->show($host)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createAgentConfiguration(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->agentConfiguration()->store($host, $data)->throw()->json();

        $this->forget($host, 'agent_configuration');

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateAgentConfiguration(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->agentConfiguration()->update($host, $data)->throw()->json();

        $this->forget($host, 'agent_configuration');

        return $result;
    }

    // --- Preanswer Times ---

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getPreanswerTimes(array $query = []): array
    {
        return $this->remember('preanswer_times', $query, fn (string $host): array => $this->connector
            ->preanswerTime()
            ->index($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createPreanswerTime(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->preanswerTime()->store($host, $data)->throw()->json();

        $this->forget($host, 'preanswer_times');

        return $result;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function deletePreanswerTime(array $query = []): array
    {
        $host = $this->hostName();

        $result = $this->connector->preanswerTime()->delete($host, $query)->throw()->json();

        $this->forget($host, 'preanswer_times');

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function bulkCreatePreanswerTimes(array $items): array
    {
        $host = $this->hostName();

        $result = $this->connector->preanswerTime()->bulkStore($host, $items)->throw()->json();

        $this->forget($host, 'preanswer_times');

        return $result;
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<string, mixed>
     */
    public function bulkDeletePreanswerTimes(array $ids): array
    {
        $host = $this->hostName();

        $result = $this->connector->preanswerTime()->bulkDelete($host, $ids)->throw()->json();

        $this->forget($host, 'preanswer_times');

        return $result;
    }

    // --- Resource Groups ---
    // Write CRUD for individual resource groups. The cached list read is
    // StatsResource-backed - see getResourceGroups() above.

    /**
     * @return array<string, mixed>
     */
    public function getResourceGroup(int $id): array
    {
        return $this->remember('resource_group.'.$id, [], fn (string $host): array => $this->connector
            ->resourceGroup()
            ->show($host, $id)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createResourceGroup(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->resourceGroup()->store($host, $data)->throw()->json();

        $this->forget($host, 'resource_groups');

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateResourceGroup(int $id, array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->resourceGroup()->update($host, $id, $data)->throw()->json();

        $this->forget($host, 'resource_groups');
        $this->forget($host, 'resource_group.'.$id);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteResourceGroup(int $id): array
    {
        $host = $this->hostName();

        $result = $this->connector->resourceGroup()->delete($host, $id)->throw()->json();

        $this->forget($host, 'resource_groups');
        $this->forget($host, 'resource_group.'.$id);

        return $result;
    }

    // --- Host Audits ---

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getHostAudits(): array
    {
        return $this->remember('host_audits', [], fn (string $host): array => $this->connector
            ->hostAudit()
            ->index($host)
            ->throw()
            ->json());
    }

    /**
     * @return array<string, mixed>
     */
    public function getHostAudit(int $id): array
    {
        return $this->remember('host_audit.'.$id, [], fn (string $host): array => $this->connector
            ->hostAudit()
            ->show($host, $id)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createHostAudit(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->hostAudit()->store($host, $data)->throw()->json();

        $this->forget($host, 'host_audits');

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateHostAudit(int $id, array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->hostAudit()->update($host, $id, $data)->throw()->json();

        $this->forget($host, 'host_audits');
        $this->forget($host, 'host_audit.'.$id);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteHostAudit(int $id): array
    {
        $host = $this->hostName();

        $result = $this->connector->hostAudit()->delete($host, $id)->throw()->json();

        $this->forget($host, 'host_audits');
        $this->forget($host, 'host_audit.'.$id);

        return $result;
    }

    // --- Host Notes ---

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getHostNotes(): array
    {
        return $this->remember('host_notes', [], fn (string $host): array => $this->connector
            ->hostNote()
            ->index($host)
            ->throw()
            ->json());
    }

    /**
     * @return array<string, mixed>
     */
    public function getHostNote(int $id): array
    {
        return $this->remember('host_note.'.$id, [], fn (string $host): array => $this->connector
            ->hostNote()
            ->show($host, $id)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createHostNote(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->hostNote()->store($host, $data)->throw()->json();

        $this->forget($host, 'host_notes');

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateHostNote(int $id, array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->hostNote()->update($host, $id, $data)->throw()->json();

        $this->forget($host, 'host_notes');
        $this->forget($host, 'host_note.'.$id);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteHostNote(int $id): array
    {
        $host = $this->hostName();

        $result = $this->connector->hostNote()->delete($host, $id)->throw()->json();

        $this->forget($host, 'host_notes');
        $this->forget($host, 'host_note.'.$id);

        return $result;
    }

    // --- CDR ---

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getCdrReport(array $query = []): array
    {
        return $this->remember('cdr_report', $query, fn (string $host): array => $this->connector
            ->cdr()
            ->report($host, $query)
            ->throw()
            ->json());
    }

    /**
     * Streams a binary xlsx export. Callers must NOT call ->json() on the
     * returned response - use ->body()/->stream() instead.
     *
     * @param  array<string, mixed>  $query
     */
    public function streamCdrExport(array $query = []): Response
    {
        $host = $this->hostName();

        return $this->connector->cdr()->export($host, $query)->throw();
    }

    // --- Reports ---
    // Scheduled report definitions. Does not wrap the public "generate"/
    // "unsubscribe" routes hit directly by email recipients.
    //
    // NOT cached - ManageScheduledReports' list is paginated/searchable, so
    // remember()'s cache key already varies by $query; create/update/delete
    // can only forget() the exact page+search the mutation itself doesn't
    // know about, so a stale list kept being served (up to cache_ttl) after
    // every edit or delete looked like the action silently failed. Same
    // reasoning as AI chat history - this list must reflect a just-made
    // change immediately.

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function getReports(array $query = []): array
    {
        $host = $this->hostName();

        return $this->connector->report()->index($host, $query)->throw()->json();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createReport(array $data): array
    {
        $host = $this->hostName();

        return $this->connector->report()->store($host, $data)->throw()->json();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateReport(string $id, array $data): array
    {
        $host = $this->hostName();

        return $this->connector->report()->update($host, $id, $data)->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteReport(string $id): array
    {
        $host = $this->hostName();

        return $this->connector->report()->delete($host, $id)->throw()->json();
    }

    // --- Alerts ---

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAlerts(): array
    {
        return $this->remember('alerts', [], fn (string $host): array => $this->connector
            ->alert()
            ->index($host)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createAlert(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->alert()->store($host, $data)->throw()->json();

        $this->forget($host, 'alerts');

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteAlert(int $id): array
    {
        $host = $this->hostName();

        $result = $this->connector->alert()->delete($host, $id)->throw()->json();

        $this->forget($host, 'alerts');

        return $result;
    }

    // --- Wallboards ---
    // Saved wallboard layout configs. For the live wallboard data itself,
    // see Wallboard Data below.

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getWallboards(): array
    {
        return $this->remember('wallboards', [], fn (string $host): array => $this->connector
            ->wallboard()
            ->index($host)
            ->throw()
            ->json());
    }

    /**
     * @return array<string, mixed>
     */
    public function getWallboard(string $uuid): array
    {
        return $this->remember('wallboard.'.$uuid, [], fn (string $host): array => $this->connector
            ->wallboard()
            ->show($host, $uuid)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createWallboard(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->wallboard()->store($host, $data)->throw()->json();

        $this->forget($host, 'wallboards');

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateWallboard(string $uuid, array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->wallboard()->update($host, $uuid, $data)->throw()->json();

        $this->forget($host, 'wallboards');
        $this->forget($host, 'wallboard.'.$uuid);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteWallboard(string $uuid): array
    {
        $host = $this->hostName();

        $result = $this->connector->wallboard()->delete($host, $uuid)->throw()->json();

        $this->forget($host, 'wallboards');
        $this->forget($host, 'wallboard.'.$uuid);

        return $result;
    }

    /**
     * AI-generates a wallboard layout. Not cached - this is a slow AI
     * generation call, and the result is a draft the caller still has to
     * persist via createWallboard()/updateWallboard().
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function buildWallboardWithAi(array $data): array
    {
        $host = $this->hostName();

        return $this->connector->wallboard()->build($host, $data)->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function activateWallboard(string $uuid): array
    {
        $host = $this->hostName();

        $result = $this->connector->wallboard()->setActive($host, $uuid)->throw()->json();

        $this->forget($host, 'wallboards');
        $this->forget($host, 'wallboard.'.$uuid);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function revertWallboard(string $uuid): array
    {
        $host = $this->hostName();

        $result = $this->connector->wallboard()->revert($host, $uuid)->throw()->json();

        $this->forget($host, 'wallboards');
        $this->forget($host, 'wallboard.'.$uuid);

        return $result;
    }

    // --- Wallboard Data ---
    // Live wallboard tile data. For the saved layout configs, see
    // Wallboards above.

    /**
     * @return array<string, mixed>
     */
    public function getWallboardHasData(bool $aggregated = false): array
    {
        return $this->remember('wallboard_data.has_data.'.($aggregated ? '1' : '0'), [], fn (string $host): array => $this->connector
            ->wallboardData()
            ->hasData($host, $aggregated)
            ->throw()
            ->json());
    }

    /**
     * @return array<string, mixed>
     */
    public function getWallboardLive(bool $aggregated = false): array
    {
        return $this->remember('wallboard_data.live.'.($aggregated ? '1' : '0'), [], fn (string $host): array => $this->connector
            ->wallboardData()
            ->live($host, $aggregated)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getWallboardSummary(array $query = [], bool $aggregated = false): array
    {
        return $this->remember('wallboard_data.summary.'.($aggregated ? '1' : '0'), $query, fn (string $host): array => $this->connector
            ->wallboardData()
            ->summary($host, $query, $aggregated)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getWallboardOverview(array $query = [], bool $aggregated = false): array
    {
        return $this->remember('wallboard_data.overview.'.($aggregated ? '1' : '0'), $query, fn (string $host): array => $this->connector
            ->wallboardData()
            ->overview($host, $query, $aggregated)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getWallboardTimeseries(array $query = [], bool $aggregated = false): array
    {
        return $this->remember('wallboard_data.timeseries.'.($aggregated ? '1' : '0'), $query, fn (string $host): array => $this->connector
            ->wallboardData()
            ->timeseries($host, $query, $aggregated)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getWallboardCalls(array $query = [], bool $aggregated = false): array
    {
        return $this->remember('wallboard_data.calls.'.($aggregated ? '1' : '0'), $query, fn (string $host): array => $this->connector
            ->wallboardData()
            ->calls($host, $query, $aggregated)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getWallboardMeta(array $query = [], bool $aggregated = false): array
    {
        return $this->remember('wallboard_data.meta.'.($aggregated ? '1' : '0'), $query, fn (string $host): array => $this->connector
            ->wallboardData()
            ->meta($host, $query, $aggregated)
            ->throw()
            ->json());
    }

    /**
     * Resolves live values for an arbitrary set of wallboard tiles. Not
     * cached - a wallboard editor needs fresh values while composing tiles.
     *
     * @param  array<int, array<string, mixed>>  $tiles
     * @return array<string, mixed>
     */
    public function resolveWallboardTiles(array $tiles, bool $aggregated = false): array
    {
        $host = $this->hostName();

        return $this->connector->wallboardData()->resolve($host, $tiles, $aggregated)->throw()->json();
    }

    /**
     * Fetches a publicly shared wallboard's live data by its share key.
     *
     * This is the one method in this class that does NOT resolve an active
     * host: callers are unauthenticated, anonymous visitors following a
     * public share link, so there is no "active PBX host" in scope for
     * them - the share key alone identifies the host and wallboard
     * server-side.
     *
     * @return array<string, mixed>
     */
    public function getPublicWallboard(string $key): array
    {
        return $this->connector->wallboardData()->publicShare($key)->throw()->json();
    }

    // --- Agent Stats ---
    // Realtime status uses REALTIME_TTL; the others the default TTL.
    // Read-only realtime/historical agent statistics, all cached at the
    // default TTL.

    /**
     * @return array<string, mixed>
     */
    public function getAgentStatsHasData(): array
    {
        return $this->remember('agent_stats.has_data', [], fn (string $host): array => $this->connector
            ->agentStats()
            ->hasData($host)
            ->throw()
            ->json());
    }

    /**
     * @return array<string, mixed>
     */
    public function getAgentStatsHasDataLive(): array
    {
        return $this->remember('agent_stats.has_data_live', [], fn (string $host): array => $this->connector
            ->agentStats()
            ->hasDataLive($host)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAgentStatsOverview(array $query = []): array
    {
        return $this->remember('agent_stats.overview', $query, fn (string $host): array => $this->connector
            ->agentStats()
            ->overview($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAgentStatsStatusBreakdown(array $query = []): array
    {
        return $this->remember('agent_stats.status_breakdown', $query, fn (string $host): array => $this->connector
            ->agentStats()
            ->statusBreakdown($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAgentStatsQueueCoverageUsers(array $query = []): array
    {
        return $this->remember('agent_stats.queue_coverage_users', $query, fn (string $host): array => $this->connector
            ->agentStats()
            ->queueCoverageUsers($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAgentStatsQueueCoverageQueues(array $query = []): array
    {
        return $this->remember('agent_stats.queue_coverage_queues', $query, fn (string $host): array => $this->connector
            ->agentStats()
            ->queueCoverageQueues($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAgentStatsQueueCoverage(array $query = []): array
    {
        return $this->remember('agent_stats.queue_coverage', $query, fn (string $host): array => $this->connector
            ->agentStats()
            ->queueCoverage($host, $query)
            ->throw()
            ->json());
    }

    /**
     * Live agent statuses: cached 10 s only (the page polls every 15 s). With the
     * default TTL (300 s) a status change took up to ~6 min to show, although the
     * API has it within seconds.
     *
     * @return array<string, mixed>
     */
    public function getAgentStatsRealtimeStatus(): array
    {
        return $this->remember('agent_stats.realtime_status', [], fn (string $host): array => $this->connector
            ->agentStats()
            ->realtimeStatus($host)
            ->throw()
            ->json(), self::REALTIME_TTL);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAgentStatsDailyActivity(array $query = []): array
    {
        return $this->remember('agent_stats.daily_activity', $query, fn (string $host): array => $this->connector
            ->agentStats()
            ->dailyActivity($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAgentStatsQueueConnection(array $query = []): array
    {
        return $this->remember('agent_stats.queue_connection', $query, fn (string $host): array => $this->connector
            ->agentStats()
            ->queueConnection($host, $query)
            ->throw()
            ->json());
    }

    // --- AI: Chat ---
    // Chat history is NOT cached - it must reflect the just-sent message
    // immediately, which a TTL-based cache would delay.

    /**
     * @return array<string, mixed>
     */
    public function sendAiChatMessage(string $message, ?string $conversationUuid = null): array
    {
        $host = $this->hostName();

        return $this->connector->ai()->chat($host, $message, $conversationUuid)->throw()->json();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAiChatHistory(): array
    {
        $host = $this->hostName();

        return $this->connector->ai()->chatHistory($host)->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function getAiChatHistoryItem(string $uuid): array
    {
        $host = $this->hostName();

        return $this->connector->ai()->showChatHistory($host, $uuid)->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteAiChatHistory(): array
    {
        $host = $this->hostName();

        return $this->connector->ai()->deleteChatHistory($host)->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function getAiUsage(): array
    {
        return $this->remember('ai.usage', [], fn (string $host): array => $this->connector
            ->ai()
            ->usage($host)
            ->throw()
            ->json());
    }

    // --- AI: Reports ---

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAiReports(): array
    {
        return $this->remember('ai.reports', [], fn (string $host): array => $this->connector
            ->ai()
            ->reports($host)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createAiReport(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->ai()->storeReport($host, $data)->throw()->json();

        $this->forget($host, 'ai.reports');

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAiReport(string $uuid): array
    {
        return $this->remember('ai.report.'.$uuid, [], fn (string $host): array => $this->connector
            ->ai()
            ->showReport($host, $uuid)
            ->throw()
            ->json());
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteAiReport(string $uuid): array
    {
        $host = $this->hostName();

        $result = $this->connector->ai()->deleteReport($host, $uuid)->throw()->json();

        $this->forget($host, 'ai.reports');
        $this->forget($host, 'ai.report.'.$uuid);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function sendAiReport(string $uuid): array
    {
        $host = $this->hostName();

        return $this->connector->ai()->sendReport($host, $uuid)->throw()->json();
    }

    // --- AI: Analytics ---
    // All cached - these are pre-computed by the backend, not interactive.

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAiAnalyticsCallLoss(array $query = []): array
    {
        return $this->remember('ai.analytics.call_loss', $query, fn (string $host): array => $this->connector
            ->ai()
            ->analyticsCallLoss($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAiAnalyticsPeakHours(array $query = []): array
    {
        return $this->remember('ai.analytics.peak_hours', $query, fn (string $host): array => $this->connector
            ->ai()
            ->analyticsPeakHours($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAiAnalyticsPeriodComparison(array $query = []): array
    {
        return $this->remember('ai.analytics.period_comparison', $query, fn (string $host): array => $this->connector
            ->ai()
            ->analyticsPeriodComparison($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAiAnalyticsAgentPerformance(array $query = []): array
    {
        return $this->remember('ai.analytics.agent_performance', $query, fn (string $host): array => $this->connector
            ->ai()
            ->analyticsAgentPerformance($host, $query)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function getAiAnalyticsAgentStatus(array $query = []): array
    {
        return $this->remember('ai.analytics.agent_status', $query, fn (string $host): array => $this->connector
            ->ai()
            ->analyticsAgentStatus($host, $query)
            ->throw()
            ->json());
    }

    // --- AI: Alerts ---

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAiAlerts(): array
    {
        return $this->remember('ai.alerts', [], fn (string $host): array => $this->connector
            ->ai()
            ->alerts($host)
            ->throw()
            ->json());
    }

    /**
     * @return array<string, mixed>
     */
    public function checkAiAlertsNow(): array
    {
        $host = $this->hostName();

        $result = $this->connector->ai()->checkAlertsNow($host)->throw()->json();

        $this->forget($host, 'ai.alerts');

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function dismissAiAlert(int $alert): array
    {
        $host = $this->hostName();

        $result = $this->connector->ai()->dismissAlert($host, $alert)->throw()->json();

        $this->forget($host, 'ai.alerts');

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAiAlertSettings(): array
    {
        return $this->remember('ai.alert_settings', [], fn (string $host): array => $this->connector
            ->ai()
            ->alertSettings($host)
            ->throw()
            ->json());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateAiAlertSettings(array $data): array
    {
        $host = $this->hostName();

        $result = $this->connector->ai()->updateAlertSettings($host, $data)->throw()->json();

        $this->forget($host, 'ai.alert_settings');

        return $result;
    }

    // --- AI: Dashboard ---

    /**
     * @return array<string, mixed>
     */
    public function getAiDashboard(): array
    {
        return $this->remember('ai.dashboard', [], fn (string $host): array => $this->connector
            ->ai()
            ->dashboard($host)
            ->throw()
            ->json());
    }

    /**
     * @return array<string, mixed>
     */
    public function refreshAiDashboard(): array
    {
        $host = $this->hostName();

        $result = $this->connector->ai()->refreshDashboard($host)->throw()->json();

        $this->forget($host, 'ai.dashboard');

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function readAllAiInsights(): array
    {
        $host = $this->hostName();

        $result = $this->connector->ai()->readAllInsights($host)->throw()->json();

        $this->forget($host, 'ai.dashboard');

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function readAiInsight(string $uuid): array
    {
        $host = $this->hostName();

        $result = $this->connector->ai()->readInsight($host, $uuid)->throw()->json();

        $this->forget($host, 'ai.dashboard');

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function dismissAiInsight(string $uuid): array
    {
        $host = $this->hostName();

        $result = $this->connector->ai()->dismissInsight($host, $uuid)->throw()->json();

        $this->forget($host, 'ai.dashboard');

        return $result;
    }

    // --- File Exports ---
    // Binary report exports on StatsResource. Callers must NOT call
    // ->json() on these - stream/save the raw response body instead.

    /**
     * @param  array<string, mixed>  $data
     */
    public function streamQueueReportFile(array $data): Response
    {
        $host = $this->hostName();

        return $this->connector->stats()->getQueueReportFile($host, $data)->throw();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function streamUserReportFile(array $data): Response
    {
        $host = $this->hostName();

        return $this->connector->stats()->getUserReportFile($host, $data)->throw();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function streamUserOutboundReportFile(array $data): Response
    {
        $host = $this->hostName();

        return $this->connector->stats()->getUserOutboundReportFile($host, $data)->throw();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function streamCallerReportFile(array $data): Response
    {
        $host = $this->hostName();

        return $this->connector->stats()->getCallerReportFile($host, $data)->throw();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function streamDidReportFile(array $data): Response
    {
        $host = $this->hostName();

        return $this->connector->stats()->getDidReportFile($host, $data)->throw();
    }

    // --- AI Helper: narrow, strictly-validated create/schedule actions ---
    // Deliberately separate from createReport()/createResourceGroup() above,
    // which call the legacy, loosely-validated manual-UI endpoints. These
    // back Contracts\PerformsExpertStatisticsActions - see
    // Services\PrismActionAssistantResponder and
    // Livewire\Docs\DocsAssistantChat::confirmAction(). Not cached: each
    // call must reflect the current, freshly-typed conversation state.

    /**
     * Dry-run validation — never persists anything. Deliberately doesn't
     * call ->throw(): a 422 {valid: false, errors: {...}} response here is
     * an expected, meaningful answer to parse, not a failure to propagate.
     *
     * @param  array<string, mixed>  $data
     * @return array{valid: bool, errors: array<string, array<int, string>>}
     */
    public function validateAiHelperReport(array $data): array
    {
        $host = $this->hostName();

        return $this->connector->aiHelper()->validateReport($host, $data)->json();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws AiFeaturesNotActivatedException if the active host's `ai_activated` flag is off
     */
    public function createAiHelperReport(array $data): array
    {
        $host = $this->hostName();
        $response = $this->connector->aiHelper()->createReport($host, $data);

        if ($response->status() === 403) {
            throw AiFeaturesNotActivatedException::make();
        }

        return $response->throw()->json();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{valid: bool, errors: array<string, array<int, string>>}
     */
    public function validateAiHelperResourceGroup(array $data): array
    {
        $host = $this->hostName();

        return $this->connector->aiHelper()->validateResourceGroup($host, $data)->json();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws AiFeaturesNotActivatedException if the active host's `ai_activated` flag is off
     */
    public function createAiHelperResourceGroup(array $data): array
    {
        $host = $this->hostName();
        $response = $this->connector->aiHelper()->createResourceGroup($host, $data);

        if ($response->status() === 403) {
            throw AiFeaturesNotActivatedException::make();
        }

        return $response->throw()->json();
    }

    /**
     * Thin wrapper around the existing sendAiChatMessage() integration —
     * this is how the action assistant "communicates with the AI analyser"
     * for data-driven decisions (busiest queues, most active caller
     * numbers, etc). No new backend endpoint: reuses `ai/chat` as-is.
     *
     * @return array<string, mixed>
     */
    public function askCallAnalytics(string $question): array
    {
        return $this->sendAiChatMessage($question);
    }

    // --- Training ---
    // Expert Statistics training (Livewire\Training\Training). Never cached:
    // every call mutates or reads per-participant state. A 404/410 from the
    // backend (unknown/expired key + email pair) surfaces as
    // InvalidTrainingKeyException.

    /**
     * Creates a training and has the backend email its key. Callers must
     * check the participant was invited first (ProvidesTrainingParticipants).
     *
     * @param  array{email: string, tenant_id: string, tenant_name?: string|null, tenant_code?: string|null, locale?: string|null, training_url?: string|null}  $data
     * @return array<string, mixed>
     */
    public function requestTrainingKey(array $data): array
    {
        return $this->connector->training()->store($this->hostName(), $data)->throw()->json();
    }

    /**
     * @param  array{email: string, key: string, locale?: string|null}  $data
     * @return array<string, mixed> training + questions + saved answers, or the summary of a completed training
     *
     * @throws InvalidTrainingKeyException
     */
    public function startTraining(array $data): array
    {
        return $this->trainingCall(fn (string $host) => $this->connector->training()->start($host, $data));
    }

    /**
     * @param  array{email: string, key: string, answers: array<int, array{question_id: int, option_id: int}>}  $data
     * @return array<string, mixed>
     *
     * @throws InvalidTrainingKeyException
     */
    public function saveTrainingAnswers(array $data): array
    {
        return $this->trainingCall(fn (string $host) => $this->connector->training()->saveAnswers($host, $data));
    }

    /**
     * @param  array{email: string, key: string}  $data
     * @return array<string, mixed> the training summary
     *
     * @throws InvalidTrainingKeyException
     */
    public function completeTraining(array $data): array
    {
        return $this->trainingCall(fn (string $host) => $this->connector->training()->complete($host, $data));
    }

    /**
     * @param  array{email: string, key: string}  $data
     * @return array<string, mixed>
     *
     * @throws InvalidTrainingKeyException
     */
    public function getTrainingSummary(array $data): array
    {
        return $this->trainingCall(fn (string $host) => $this->connector->training()->summary($host, $data));
    }

    /**
     * @param  \Closure(string): Response  $send
     * @return array<string, mixed>
     */
    private function trainingCall(\Closure $send): array
    {
        $response = $send($this->hostName());

        if (in_array($response->status(), [404, 410], true)) {
            throw InvalidTrainingKeyException::make(expired: $response->status() === 410);
        }

        return $response->throw()->json();
    }

    // --- 3CX configuration audit ---

    /**
     * Score, area scores, coverage, counts, top recommendations and trend.
     *
     * @param  array<string, mixed>  $query  start_date, end_date
     * @return array<string, mixed>
     *
     * @throws ConfigAuditNotAvailableException when no backup has been analysed yet
     * @throws AiFeaturesNotActivatedException when the host's AI features are off
     */
    public function getConfigAudit(array $query = []): array
    {
        return $this->configAuditRead('summary', $query, fn (string $host) => $this->connector->configAudit()->summary($host, $query));
    }

    /**
     * @param  array<string, mixed>  $query  category[], code[], area[], object, did, search, page, per_page, start_date, end_date
     * @return array<string, mixed>
     */
    public function getConfigAuditFindings(array $query = []): array
    {
        return $this->configAuditRead('findings', $query, fn (string $host) => $this->connector->configAudit()->findings($host, $query));
    }

    /**
     * @param  array<string, mixed>  $query  search, page, per_page, start_date, end_date
     * @return array<string, mixed>
     */
    public function getConfigAuditRoutes(array $query = []): array
    {
        return $this->configAuditRead('routes', $query, fn (string $host) => $this->connector->configAudit()->routes($host, $query));
    }

    /**
     * @param  array<string, mixed>  $query  start_date, end_date
     * @return array<string, mixed>
     */
    public function getConfigAuditRoute(string $did, array $query = []): array
    {
        $route = $this->configAuditRead('route.'.$did, $query, fn (string $host) => $this->connector->configAudit()->route($host, $did, $query));

        // The call flow sheet is still being summarised by the API: not kept,
        // the page asks again until it is ready.
        if (! empty($route['sheet']['pending'])) {
            $version = (int) Cache::get($this->configAuditVersionKey($this->hostName()), 0);
            $this->forget($this->hostName(), "config_audit.v{$version}.route.{$did}", $query);
        }

        return $route;
    }

    /**
     * @param  array<string, mixed>  $query  start_date, end_date
     * @return array<string, mixed>
     */
    public function getConfigAuditQueues(array $query = []): array
    {
        return $this->configAuditRead('queues', $query, fn (string $host) => $this->connector->configAudit()->queues($host, $query));
    }

    /**
     * @param  array<string, mixed>  $query  search, page, per_page, start_date, end_date
     * @return array<string, mixed>
     */
    public function getConfigAuditAgents(array $query = []): array
    {
        return $this->configAuditRead('agents', $query, fn (string $host) => $this->connector->configAudit()->agents($host, $query));
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfigAuditHistory(int $limit = 30): array
    {
        return $this->configAuditRead('history', ['limit' => $limit], fn (string $host) => $this->connector->configAudit()->history($host, ['limit' => $limit]));
    }

    /**
     * Markdown report of the latest audit (not cached).
     */
    public function getConfigAuditReport(): string
    {
        return $this->configAuditResponse($this->connector->configAudit()->report($this->hostName()))->body();
    }

    /**
     * Re-run the audit on the latest backup and re-evaluate the score. Every
     * cached read of the host's audit is invalidated (cache version bump).
     *
     * @return array<string, mixed>
     */
    public function refreshConfigAudit(): array
    {
        $host = $this->hostName();
        $result = $this->configAuditResponse($this->connector->configAudit()->refresh($host))->json();

        $this->bumpConfigAuditVersion($host);

        return $result;
    }

    /**
     * Mark a finding of the latest audit as expected for the host, in the
     * name of the signed-in user. Every cached read of the audit is invalidated.
     *
     * @return array<string, mixed>
     */
    public function acceptConfigAuditFinding(string $findingId, ?string $note = null): array
    {
        $host = $this->hostName();
        $user = auth()->user();
        $result = $this->configAuditResponse($this->connector->configAudit()->accept($host, [
            'finding' => $findingId,
            'note' => $note,
            'accepted_by' => $user?->name ?? $user?->email,
        ]))->json();

        $this->bumpConfigAuditVersion($host);

        return $result ?? [];
    }

    /**
     * Report a finding marked as expected again.
     *
     * @return array<string, mixed>
     */
    public function revokeConfigAuditAcceptance(int $acceptanceId): array
    {
        $host = $this->hostName();
        $result = $this->configAuditResponse($this->connector->configAudit()->revokeAcceptance($host, $acceptanceId))->json();

        $this->bumpConfigAuditVersion($host);

        return $result ?? [];
    }

    /**
     * Files provided for the audit and the Call Flow Apps sources can be given for.
     *
     * @return array<string, mixed>
     */
    public function getConfigAuditFiles(): array
    {
        return $this->configAuditResponse($this->connector->configAudit()->files($this->hostName()))->json() ?? [];
    }

    /**
     * Upload a file for the audit (kind backup, call_flow or prompts). A file
     * the server refuses throws ConfigAuditFileRefusedException with its reason.
     *
     * @param  array<string, string|null>  $fields
     * @return array<string, mixed>
     */
    public function uploadConfigAuditFile(string $kind, string $path, string $fileName, array $fields = []): array
    {
        $host = $this->hostName();
        $response = $this->connector->configAudit()->uploadFile($host, $kind, $path, $fileName, $fields);
        if ($response->status() === 422) {
            throw new ConfigAuditFileRefusedException((string) ($response->json('error') ?? $response->json('message') ?? 'File refused.'));
        }

        $result = $this->configAuditResponse($response)->json() ?? [];
        $this->bumpConfigAuditVersion($host);

        return $result;
    }

    public function deleteConfigAuditCallFlow(string $app): void
    {
        $host = $this->hostName();
        $this->configAuditResponse($this->connector->configAudit()->deleteCallFlow($host, $app));
        $this->bumpConfigAuditVersion($host);
    }

    private function bumpConfigAuditVersion(string $host): void
    {
        Cache::forever($this->configAuditVersionKey($host), (int) Cache::get($this->configAuditVersionKey($host), 0) + 1);
    }

    /**
     * Cached read of a config-audit endpoint. The cache key carries a
     * per-host version so that refreshConfigAudit() invalidates every
     * filter / period combination at once.
     *
     * @param  array<string, mixed>  $query
     * @param  \Closure(string): Response  $send
     */
    private function configAuditRead(string $endpoint, array $query, \Closure $send): array
    {
        $version = (int) Cache::get($this->configAuditVersionKey($this->hostName()), 0);

        return $this->remember("config_audit.v{$version}.{$endpoint}", $query, fn (string $host): array => $this->configAuditResponse($send($host))->json() ?? []);
    }

    private function configAuditResponse(Response $response): Response
    {
        return match ($response->status()) {
            403 => throw AiFeaturesNotActivatedException::make(),
            404 => throw ConfigAuditNotAvailableException::make(),
            default => $response->throw(),
        };
    }

    private function configAuditVersionKey(string $host): string
    {
        return "expert-statistics.config_audit.version.{$host}";
    }

    /**
     * @param  array<string, mixed>  $query
     */
    protected function remember(string $keySuffix, array $query, \Closure $resolve, ?int $ttl = null): array
    {
        $host = $this->hostName();
        $cacheKey = "expert-statistics.{$keySuffix}.{$host}.".md5(serialize($query));

        return Cache::remember($cacheKey, $ttl ?? $this->defaultTtl, fn (): array => $resolve($host));
    }

    /**
     * Best-effort cache invalidation for a write: forgets the cache entry a
     * matching remember() read would have used. Callers pass the same
     * $keySuffix (and, if the read varies by query, the same $query) as the
     * read method(s) it could have staled.
     *
     * @param  array<string, mixed>  $query
     */
    protected function forget(string $host, string $keySuffix, array $query = []): void
    {
        Cache::forget("expert-statistics.{$keySuffix}.{$host}.".md5(serialize($query)));
    }
}
