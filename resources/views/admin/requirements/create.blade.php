@extends('layouts.admin')

@section('title', 'Tambah Persyaratan')

@section('content')
    <div class="admin-content"><p class="eyebrow">KONTEN WEBSITE</p><h1>Tambah persyaratan</h1>
        @include('admin.requirements.form', ['action' => route('admin.requirements.store'), 'editing' => false])
    </div>
@endsection
