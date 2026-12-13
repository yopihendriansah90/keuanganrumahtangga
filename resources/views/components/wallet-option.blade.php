@props(['wallet', 'field' => 'wallet_id', 'selected' => null])
<option value="{{ $wallet->id }}" @selected($selected ?? (old($field) == $wallet->id)) {{ $attributes }}>{{ $wallet->name }} · {{ ucfirst($wallet->owner) }}@if($wallet->account_number) · {{ $wallet->institution }} {{ $wallet->account_number }}@endif</option>
