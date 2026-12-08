@extends('layouts.admin')

@section('title', 'Ubah '.$car->name)

@section('content')
    <div class="admin-content"><p class="eyebrow">DATA KENDARAAN</p><h1>{{ $car->name }}</h1>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        @include('admin.cars.form', ['action' => route('admin.cars.update', $car), 'editing' => true])
    </div>
@endsection
