@extends('layouts.app')

@section('title', 'Admin')

@section('content')
    <section class="admin-page"><div class="admin-panel">
        <p class="eyebrow">AREA ADMIN</p><h1>Masuk dashboard</h1>
        @if ($errors->any())<div class="form-error">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('admin.login') }}">
            @csrf
            <label for="email">Email admin</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username">
            <label for="password">Kata sandi</label>
            <div class="password-field">
                <input id="password" name="password" type="password" required autocomplete="current-password">
                <button class="password-toggle" type="button" data-password-toggle="password" aria-label="Lihat kata sandi" aria-pressed="false" title="Lihat kata sandi">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
            </div>
            <button class="button button-gold" type="submit">Masuk</button>
        </form>
    </div></section>
@endsection
