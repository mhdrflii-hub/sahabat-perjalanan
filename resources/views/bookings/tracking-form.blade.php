@extends('layouts.app')

@section('title', 'Lacak Booking')

@section('content')
    <section class="admin-page"><div class="admin-panel">
        <p class="eyebrow">STATUS PERMINTAAN</p><h1>Lacak booking</h1>
        <p>Masukkan kode booking dan token privat yang diberikan setelah permintaan dibuat.</p>
        @if ($errors->any())<div class="form-error">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('bookings.track') }}">
            @csrf
            <label for="reference">Kode booking</label><input id="reference" name="reference" value="{{ old('reference') }}" required maxlength="20">
            <label for="tracking_token">Token pelacakan privat</label><input id="tracking_token" name="tracking_token" value="{{ old('tracking_token') }}" required minlength="64" maxlength="64">
            <button class="button button-gold" type="submit">Lacak status</button>
        </form>
    </div></section>
@endsection
