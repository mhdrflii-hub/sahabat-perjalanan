@extends('layouts.admin')

@section('title', 'Tambah Kendaraan')

@section('content')
    <div class="admin-content"><p class="eyebrow">DATA KENDARAAN</p><h1>Tambah kendaraan</h1>
        @include('admin.cars.form', ['action' => route('admin.cars.store'), 'editing' => false])
    </div>
@endsection
