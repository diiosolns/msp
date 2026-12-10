@extends('layouts.app')
@section('title', 'Accounting Dashboard')
@section('content')
@include('dashboard.partials.shell', ['pageTitle' => 'Accounting Dashboard', 'pageDescription' => 'Financial balances, repayment activity and journal oversight'])
@endsection
