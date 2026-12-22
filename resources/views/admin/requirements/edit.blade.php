@extends('layouts.admin')

@section('title', 'Ubah Persyaratan')

@section('content')
    <div class="admin-content"><p class="eyebrow">KONTEN WEBSITE</p><h1>Ubah persyaratan</h1>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        @include('admin.requirements.form', ['action' => route('admin.requirements.update', $requirement), 'editing' => true])
    </div>
@endsection
