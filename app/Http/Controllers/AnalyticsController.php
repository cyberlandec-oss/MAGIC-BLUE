<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Platform;
use App\Http\Requests\AnalyticsFilterRequest;
use App\Services\Metrics\AnalyticsReport;
use App\Support\InstanceSettings;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse as SymfonyStreamedResponse;

class AnalyticsController extends Controller
{
    public function __construct(private readonly AnalyticsReport $report) {}

    public function index(AnalyticsFilterRequest $request, InstanceSettings $settings): Response
    {
        $payload = $this->payload($request);

        return Inertia::render('analytics/index', [
            ...$payload,
            'rangeDays' => $payload['filters']['days'],
            'polling' => [
                'post_metrics_enabled' => collect(Platform::cases())
                    ->mapWithKeys(fn (Platform $platform): array => [
                        $platform->value => $settings->postMetricsPollingEnabled($platform),
                    ])
                    ->all(),
                'account_metrics_enabled' => collect(Platform::cases())
                    ->mapWithKeys(fn (Platform $platform): array => [
                        $platform->value => $settings->accountMetricsPollingEnabled($platform),
                    ])
                    ->all(),
            ],
        ]);
    }

    public function print(AnalyticsFilterRequest $request): Response
    {
        return Inertia::render('analytics/report-print', $this->payload($request));
    }

    public function exportCsv(AnalyticsFilterRequest $request): SymfonyStreamedResponse
    {
        $payload = $this->payload($request);
        $filename = 'analytics-'.$payload['filters']['from'].'-'.$payload['filters']['to'].'.csv';

        return response()->streamDownload(function () use ($payload): void {
            $stream = fopen('php://output', 'w');

            if ($stream === false) {
                throw new \RuntimeException('Unable to open the CSV output stream.');
            }

            $writeRow = function (array $row) use ($stream): void {
                fputcsv($stream, array_map($this->csvSafeValue(...), $row), ',', '"', '');
            };

            $writeRow(['section', 'field', 'value', 'measured', 'total']);
            $writeRow(['report', 'workspace', $payload['workspace']['name']]);
            $writeRow(['report', 'period_start', $payload['filters']['from_at']]);
            $writeRow(['report', 'period_end', $payload['filters']['to_at']]);
            $writeRow(['report', 'platform', $payload['filters']['platform'] ?? 'all']);
            $writeRow(['report', 'account_id', $payload['filters']['account_id'] ?? 'all']);
            $writeRow(['report', 'timezone', $payload['filters']['timezone']]);
            $writeRow(['report', 'generated_at', $payload['generatedAt']]);
            $writeRow(['summary', 'followers', $payload['summary']['followers']['value'], $payload['summary']['followers']['coverage']['measured'], $payload['summary']['followers']['coverage']['total']]);
            $writeRow(['summary', 'engagement', $payload['summary']['engagement']['value'], $payload['summary']['engagement']['coverage']['measured'], $payload['summary']['engagement']['coverage']['total']]);
            $writeRow(['summary', 'published_posts', $payload['summary']['posts']['value']]);

            foreach ($payload['definitions'] as $definition) {
                $writeRow(['definition', 'metric', $definition]);
            }

            $writeRow(['accounts', 'id', 'platform', 'handle', 'followers', 'followers_delta']);

            foreach ($payload['accounts'] as $account) {
                $writeRow([
                    'account',
                    $account['id'],
                    $account['platform'],
                    $account['handle'],
                    $account['latest_followers'],
                    $account['followers_delta'],
                ]);
            }

            $writeRow(['posts', 'post_id', 'platforms', 'published_at', 'engagement', 'measured_targets', 'total_targets']);

            foreach ($payload['posts'] as $post) {
                $writeRow([
                    'post',
                    $post['id'],
                    implode('|', $post['platforms']),
                    $post['published_at'],
                    $post['engagement'],
                    $post['measured_targets'],
                    $post['total_targets'],
                ]);
            }

            $writeRow(['ranking', 'post_id', 'platforms', 'published_at', 'engagement', 'measured_targets', 'total_targets']);

            foreach ($payload['ranking'] as $post) {
                $writeRow([
                    'ranked_post',
                    $post['id'],
                    implode('|', $post['platforms']),
                    $post['published_at'],
                    $post['engagement'],
                    $post['measured_targets'],
                    $post['total_targets'],
                ]);
            }

            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function csvSafeValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_match('/^[\s\x00-\x1F]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(AnalyticsFilterRequest $request): array
    {
        return $this->report->build(
            $this->report->filters((string) $request->user()->current_workspace_id, $request->validated()),
        );
    }
}
