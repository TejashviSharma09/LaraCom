<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class StaffAnalyticsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('view-revenue');
        $data = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'environment' => 'required|in:sandbox,live',
            'currency' => 'required|in:USD',
            'timezone' => 'required|in:UTC',
        ]);
        $from = CarbonImmutable::parse($data['from'], 'UTC')->startOfDay();
        $to = CarbonImmutable::parse($data['to'], 'UTC')->startOfDay()->addDay();
        if ($from->diffInDays($to) > 90) {
            throw ValidationException::withMessages(['to' => 'Choose at most 90 calendar days.']);
        }
        // Cohort = order creation dates, not settlement dates; report current confirmed refunds.
        $cohort = DB::table('orders as o')->join('payment_attempts as p', 'p.order_id', '=', 'o.id')
            ->where('p.environment', $data['environment'])->where('o.currency', $data['currency'])
            ->whereColumn('p.currency', 'o.currency')->where('o.created_at', '>=', $from)
            ->where('o.created_at', '<', $to);
        $counts = (clone $cohort)->selectRaw('o.status as label, COUNT(*) as value')->groupBy('o.status')
            ->orderBy('o.status')->get()->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->value]);
        $paid = (clone $cohort)->whereIn('o.status', ['paid', 'refunded'])
            ->whereIn('p.status', ['succeeded', 'refunded'])->whereNotNull('o.total_minor')
            ->whereColumn('p.amount_minor', 'o.total_minor');
        $refunds = DB::table('payment_refunds')->where('status', 'succeeded')
            ->selectRaw('payment_attempt_id, currency, SUM(amount_minor) as refunded')
            ->groupBy('payment_attempt_id', 'currency');
        $daily = (clone $paid)->leftJoinSub($refunds, 'r', fn ($j) => $j->on('r.payment_attempt_id', '=', 'p.id')->on('r.currency', '=', 'p.currency'))
            ->selectRaw('DATE(o.created_at) as day, SUM(o.total_minor) as gross, SUM(COALESCE(r.refunded, 0)) as refunds')
            ->groupByRaw('DATE(o.created_at)')->orderBy('day')->get()->keyBy('day');
        $series = [];
        for ($date = $from; $date < $to; $date = $date->addDay()) {
            $row = $daily->get($date->toDateString());
            $gross = (int) ($row->gross ?? 0);
            $refund = (int) ($row->refunds ?? 0);
            $series[] = ['day' => $date->toDateString(), 'gross_minor' => $gross, 'refund_minor' => $refund, 'net_minor' => $gross - $refund];
        }
        $gateways = (clone $paid)->selectRaw('p.gateway as label, COUNT(*) as value')->groupBy('p.gateway')
            ->orderBy('p.gateway')->get()->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->value]);
        $products = (clone $paid)->join('order_items as i', 'i.order_id', '=', 'o.id')
            ->selectRaw('i.product_title as label, SUM(i.quantity) as value')
            ->groupBy('i.product_title')->orderByDesc('value')->orderBy('label')->limit(10)->get()
            ->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->value]);
        return response()->json(['data' => [
            'currency' => $data['currency'], 'timezone' => 'UTC', 'environment' => $data['environment'],
            'daily' => $series, 'states' => $counts, 'gateways' => $gateways, 'products' => $products,
        ]])->header('Cache-Control', 'private, no-store');
    }
}
