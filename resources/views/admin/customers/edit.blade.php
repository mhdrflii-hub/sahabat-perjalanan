@extends('layouts.admin')
@section('title', 'Edit Data Pelanggan')
@section('content')
<h1>Edit Data Pelanggan</h1>
<form method="POST" action="{{ route('admin.customers.update', $customer) }}">@csrf @method('PUT') @include('admin.customers._form')</form>
@endsection
