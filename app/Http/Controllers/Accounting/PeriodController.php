<?php

namespace App\Http\Controllers\Accounting;

use App\Exceptions\PeriodClosingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClosePeriodRequest;
use App\Http\Requests\ReopenPeriodRequest;
use App\Models\Domain\Accounting\AccountingPeriod;
use App\Services\Accounting\PeriodClosingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class PeriodController extends Controller
{
    public function close(
        ClosePeriodRequest $request,
        AccountingPeriod $period,
        PeriodClosingService $service
    ): JsonResponse {
        $data = $request->validated();
        $actorId = $data['actor_id'] ?? $request->user()?->id;
        $correlationId = $data['correlation_id'] ?? (string) Str::uuid();

        try {
            $period = $service->close($period, $actorId, $correlationId);
        } catch (PeriodClosingException $exception) {
            return response()->json([
                'period_id' => $period->period_code,
                'status' => $period->status,
                'message' => $exception->getMessage(),
                'correlation_id' => $correlationId,
            ], 422);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'period_id' => $period->period_code,
                'status' => AccountingPeriod::STATUS_FAILED,
                'message' => 'Ocurrió un error inesperado durante el cierre.',
                'correlation_id' => $correlationId,
            ], 500);
        }

        $period->load([
            'periodAggregates.account',
        ]);

        return response()->json([
            'period_id' => $period->period_code,
            'status' => $period->status,
            'validated_at' => optional($period->validated_at)->toIso8601String(),
            'aggregated_at' => optional($period->aggregated_at)->toIso8601String(),
            'locked_at' => optional($period->locked_at)->toIso8601String(),
            'published_at' => optional($period->published_at)->toIso8601String(),
            'correlation_id' => $correlationId,
            'aggregates' => $period->periodAggregates->map(function ($aggregate) {
                return [
                    'account_code' => $aggregate->account->code,
                    'account_name' => $aggregate->account->name,
                    'opening_balance' => (float) $aggregate->opening_balance,
                    'debit_total' => (float) $aggregate->debit_total,
                    'credit_total' => (float) $aggregate->credit_total,
                    'closing_balance' => (float) $aggregate->closing_balance,
                ];
            }),
        ]);
    }

    public function reopen(
        ReopenPeriodRequest $request,
        AccountingPeriod $period,
        PeriodClosingService $service
    ): JsonResponse {
        $data = $request->validated();
        $actorId = $data['actor_id'] ?? $request->user()?->id;
        $correlationId = $data['correlation_id'] ?? (string) Str::uuid();

        try {
            $period = $service->reopen(
                $period,
                $actorId,
                $data['reason'] ?? null,
                $data['reversal_entry_ids'] ?? [],
                $correlationId
            );
        } catch (PeriodClosingException $exception) {
            return response()->json([
                'period_id' => $period->period_code,
                'status' => $period->status,
                'message' => $exception->getMessage(),
                'correlation_id' => $correlationId,
            ], 422);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'period_id' => $period->period_code,
                'status' => $period->status,
                'message' => 'Unexpected error reopening period.',
                'correlation_id' => $correlationId,
            ], 500);
        }

        return response()->json([
            'period_id' => $period->period_code,
            'status' => $period->status,
            'reopened_at' => optional($period->reopened_at)->toIso8601String(),
            'correlation_id' => $correlationId,
        ]);
    }

    public function report(AccountingPeriod $period): JsonResponse
    {
        $period->load('periodAggregates.account');

        $aggregates = $period->periodAggregates->map(function ($aggregate) {
            return [
                'account_code' => $aggregate->account->code,
                'account_name' => $aggregate->account->name,
                'opening_balance' => (float) $aggregate->opening_balance,
                'debit_total' => (float) $aggregate->debit_total,
                'credit_total' => (float) $aggregate->credit_total,
                'closing_balance' => (float) $aggregate->closing_balance,
            ];
        });

        $openingTotal = $period->periodAggregates->sum('opening_balance');
        $debitTotal = $period->periodAggregates->sum('debit_total');
        $creditTotal = $period->periodAggregates->sum('credit_total');
        $closingTotal = $period->periodAggregates->sum('closing_balance');

        return response()->json([
            'period_id' => $period->period_code,
            'status' => $period->status,
            'opening_total' => (float) $openingTotal,
            'debit_total' => (float) $debitTotal,
            'credit_total' => (float) $creditTotal,
            'closing_total' => (float) $closingTotal,
            'difference' => (float) round($debitTotal - $creditTotal, 4),
            'aggregates' => $aggregates,
        ]);
    }
}
