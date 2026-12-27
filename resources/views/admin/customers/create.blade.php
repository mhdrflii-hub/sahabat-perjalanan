@extends('layouts.admin')
@section('title', 'Tambah Data Pelanggan')
@section('content')
<h1>Tambah Pelanggan Manual</h1>
<form method="POST" action="{{ route('admin.customers.store') }}">@csrf @include('admin.customers._form')</form>
@endsection
