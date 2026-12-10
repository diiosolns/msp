@extends('layouts.app')
@section('title', 'Cashier Dashboard')
@section('content')
@include('dashboard.partials.shell', ['pageTitle' => 'Cashier Dashboard', 'pageDescription' => 'Cash movements, collections and savings balances'])
@endsection
