@php
  $money = fn (float|int $amount): string => number_format($amount, 2);
  $monthLabel = function (string $key): string {
      [$year, $month] = explode('-', $key);

      return __('statement.months.'.(int) $month).' '.$year;
  };
  $member = $statement['member'];
@endphp
<!DOCTYPE html>
<html lang="sw">
<head>
  <meta charset="utf-8">
  <title>{{ __('statement.title') }} - {{ $group->name }}</title>
  <style>
    @page { margin: 12mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #212529; }
    h1 { font-size: 16px; margin: 0; }
    h2 { font-size: 11px; margin: 14px 0 4px; }
    .meta { color: #6c757d; margin: 2px 0 10px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    th, td { border: 1px solid #adb5bd; padding: 3px 4px; text-align: left; }
    th { background: #e9ecef; }
    .num { text-align: right; }
    tfoot td { font-weight: bold; background: #f8f9fa; }
  </style>
</head>
<body>
  <h1>{{ $group->name }}</h1>
  <div class="meta">
    {{ __('statement.title') }} &middot; {{ $member['name'] }} ({{ $member['member_number'] }}) &middot; {{ __('statement.phone') }}: {{ $member['phone'] }}
    &middot; {{ __('statement.cycle') }}: {{ $cycle->name }} &middot; {{ __('statement.printed') }}: {{ now()->toDateString() }}
  </div>

  <h2>{{ __('statement.shares') }}</h2>
  <table>
    <thead>
      <tr>
        <th></th>
        @foreach ($statement['months'] as $month)<th class="num">{{ $monthLabel($month['key']) }}</th>@endforeach
        <th class="num">{{ __('statement.total') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>{{ __('statement.shares_count') }}</td>
        @foreach ($statement['shares']['rows'] as $row)<td class="num">{{ $row['shares'] }}</td>@endforeach
        <td class="num">{{ $statement['shares']['total_shares'] }}</td>
      </tr>
      <tr>
        <td>{{ __('statement.amount') }}</td>
        @foreach ($statement['shares']['rows'] as $row)<td class="num">{{ $money($row['amount']) }}</td>@endforeach
        <td class="num">{{ $money($statement['shares']['total_amount']) }}</td>
      </tr>
    </tbody>
  </table>

  <h2>{{ __('statement.contributions') }}</h2>
  <table>
    <thead>
      <tr>
        <th>{{ __('statement.fund') }}</th>
        @foreach ($statement['months'] as $month)<th class="num">{{ $monthLabel($month['key']) }}</th>@endforeach
        <th class="num">{{ __('statement.total') }}</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($statement['contributions']['funds'] as $fund)
        <tr>
          <td>{{ $fund['name'] }}</td>
          @foreach ($fund['months'] as $amount)<td class="num">{{ $money($amount) }}</td>@endforeach
          <td class="num">{{ $money($fund['total']) }}</td>
        </tr>
      @empty
        <tr><td colspan="{{ count($statement['months']) + 2 }}">{{ __('statement.nothing') }}</td></tr>
      @endforelse
    </tbody>
    @if (count($statement['contributions']['funds']))
      <tfoot>
        <tr>
          <td>{{ __('statement.total') }}</td>
          @foreach ($statement['contributions']['totals'] as $amount)<td class="num">{{ $money($amount) }}</td>@endforeach
          <td class="num">{{ $money($statement['contributions']['grand_total']) }}</td>
        </tr>
      </tfoot>
    @endif
  </table>

  <h2>{{ __('statement.loans') }}</h2>
  <table>
    <thead>
      <tr>
        @foreach (['loan', 'product', 'disbursed', 'maturity'] as $heading)<th>{{ __('statement.'.$heading) }}</th>@endforeach
        @foreach (['principal', 'interest', 'penalty', 'total_payable', 'paid', 'balance'] as $heading)<th class="num">{{ __('statement.'.$heading) }}</th>@endforeach
        <th>{{ __('statement.status') }}</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($statement['loans']['rows'] as $loan)
        <tr>
          <td>{{ $loan['loan_number'] }}</td>
          <td>{{ $loan['product'] }}</td>
          <td>{{ $loan['disbursement_date'] }}</td>
          <td>{{ $loan['maturity_date'] }}</td>
          <td class="num">{{ $money($loan['principal']) }}</td>
          <td class="num">{{ $money($loan['interest']) }}</td>
          <td class="num">{{ $money($loan['penalty']) }}</td>
          <td class="num">{{ $money($loan['total_payable']) }}</td>
          <td class="num">{{ $money($loan['paid']) }}</td>
          <td class="num">{{ $money($loan['balance']) }}</td>
          <td>{{ \Illuminate\Support\Facades\Lang::has('statement.statuses.'.$loan['status']) ? __('statement.statuses.'.$loan['status']) : $loan['status'] }}</td>
        </tr>
      @empty
        <tr><td colspan="11">{{ __('statement.nothing') }}</td></tr>
      @endforelse
    </tbody>
    @if (count($statement['loans']['rows']))
      <tfoot>
        <tr>
          <td colspan="4">{{ __('statement.total') }}</td>
          <td class="num">{{ $money($statement['loans']['totals']['principal']) }}</td>
          <td></td><td></td>
          <td class="num">{{ $money($statement['loans']['totals']['total_payable']) }}</td>
          <td class="num">{{ $money($statement['loans']['totals']['paid']) }}</td>
          <td class="num">{{ $money($statement['loans']['totals']['balance']) }}</td>
          <td></td>
        </tr>
      </tfoot>
    @endif
  </table>
</body>
</html>
