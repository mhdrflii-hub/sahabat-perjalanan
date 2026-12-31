@extends('layouts.admin')
@section('title', 'Edit Data Pelanggan')
@section('content')
<h1>Edit Data Pelanggan</h1>
@if(session('status'))<p class="success-message">{{ session('status') }}</p>@endif
<form method="POST" action="{{ route('admin.customers.update', $customer) }}">@csrf @method('PUT') @include('admin.customers._form')</form>
@include('admin.customers._document-slots')
@endsection
