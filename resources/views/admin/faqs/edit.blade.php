@extends('layouts.admin')

@section('title', 'Ubah FAQ')

@section('content')
    <div class="admin-content"><p class="eyebrow">KONTEN WEBSITE</p><h1>Ubah FAQ</h1>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        @include('admin.faqs.form', ['action' => route('admin.faqs.update', $faq), 'editing' => true])
    </div>
@endsection
