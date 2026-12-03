@props(['wallet', 'field' => 'wallet_id'])
<option value="{{ $wallet->id }}" @selected(old($field) == $wallet->id) {{ $attributes }}>{{ $wallet->name }} · {{ ucfirst($wallet->owner) }}@if($wallet->account_number) · {{ $wallet->institution }} {{ $wallet->account_number }}@endif</option>
