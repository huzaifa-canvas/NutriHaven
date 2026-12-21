<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WaterLog;
use App\Support\MealTracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Water Intake card on Meal Tracking. The totals also appear in /meals/summary.
 */
class WaterLogController extends Controller
{
    /**
     * Water entries in a date range, newest first, with the total and the goal for the range.
     *
     * Query: period (+ today), or start_date + end_date. See MealTracking::rangeValidator().
     */
    public function index(Request $request)
    {
        $member = Auth::user();

        $validator = MealTracking::rangeValidator($request);
        if ($validator->fails()) {
            return MealTracking::invalid($validator);
        }

        try {
            [$startDay, $endDay] = MealTracking::resolveRange($request);
            $logs = WaterLog::where('member_id', $member->member_id)
                ->whereBetween('log_date', [$startDay->format('Y-m-d'), $endDay->format('Y-m-d')])
                ->orderByDesc('log_date')
                ->orderByDesc('id')
                ->get();

            $days = MealTracking::rangeDays($startDay, $endDay);
            $goal = MealTracking::goals($member->member_id)['water_ml'] * $days;
            $total = (int) $logs->sum('amount_ml');

            return response()->json([
                'status' => true,
                'message' => 'Water intake retrieved successfully',
                'data' => [
                    'start_date' => $startDay->format('Y-m-d'),
                    'end_date' => $endDay->format('Y-m-d'),
                    'consumed_ml' => $total,
                    'goal_ml' => $goal,
                    'left_ml' => max($goal - $total, 0),
                    'items' => $logs->map(fn ($log) => $this->present($log)),
                ],
            ], 200);
        } catch (\Throwable $th) {
            return $this->serverError('Water list error', $th);
        }
    }

    /**
     * Add water ("+" on the Water Intake card).
     * Body: amount_ml (1-5000), log_date (Y-m-d, the member's local date)
     */
    public function store(Request $request)
    {
        $member = Auth::user();

        $validator = Validator::make($request->all(), [
            'amount_ml' => ['required', 'integer', 'min:1', 'max:5000'],
            'log_date' => ['required', 'date_format:Y-m-d'],
        ], [
            'amount_ml.*' => 'Please enter an amount of water between 1 and 5000 ml.',
            'log_date.*' => 'Please choose a date.',
        ]);
        if ($validator->fails()) {
            return MealTracking::invalid($validator);
        }

        try {
            $log = WaterLog::create([
                'member_id' => $member->member_id,
                'log_date' => $request->log_date,
                'amount_ml' => (int) $request->amount_ml,
            ]);

            $dayTotal = (int) WaterLog::where('member_id', $member->member_id)
                ->where('log_date', $request->log_date)
                ->sum('amount_ml');

            return response()->json([
                'status' => true,
                'message' => 'Water added successfully',
                'data' => array_merge($this->present($log), [
                    'day_total_ml' => $dayTotal,
                    'day_goal_ml' => MealTracking::goals($member->member_id)['water_ml'],
                ]),
            ], 201);
        } catch (\Throwable $th) {
            return $this->serverError('Water create error', $th);
        }
    }

    /**
     * Remove a water entry (undo).
     */
    public function destroy($id)
    {
        $deleted = WaterLog::where('member_id', Auth::user()->member_id)->where('id', $id)->delete();

        if (!$deleted) {
            return response()->json([
                'status' => false,
                'message' => 'This water entry could not be found. It may have been deleted.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'message' => 'Water entry deleted successfully',
        ], 200);
    }

    private function present(WaterLog $log): array
    {
        return [
            'id' => $log->id,
            'log_date' => $log->log_date?->format('Y-m-d'),
            'amount_ml' => $log->amount_ml,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }

    private function serverError(string $context, \Throwable $th)
    {
        Log::error($context . ': ' . $th->getMessage(), ['file' => $th->getFile(), 'line' => $th->getLine()]);

        return response()->json(['status' => false, 'message' => MealTracking::MSG_GENERIC], 500);
    }
}
