@extends('layouts.app')

@section('title', 'Admin')

@section('content')
    <section class="admin-page"><div class="admin-panel">
        <p class="eyebrow">AREA ADMIN</p><h1>Masuk dashboard</h1>
        @if ($errors->any())<div class="form-error">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('admin.login') }}">
            @csrf
            <label for="email">Email admin</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username">
            <label for="password">Kata sandi</label><input id="password" name="password" type="password" required autocomplete="current-password">
            <button class="button button-gold" type="submit">Masuk</button>
        </form>
    </div></section>
@endsection
