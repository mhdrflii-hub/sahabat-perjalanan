@extends('layouts.admin')

@section('title', 'Tambah FAQ')

@section('content')
    <div class="admin-content"><p class="eyebrow">KONTEN WEBSITE</p><h1>Tambah FAQ</h1>
        @include('admin.faqs.form', ['action' => route('admin.faqs.store'), 'editing' => false])
    </div>
@endsection
