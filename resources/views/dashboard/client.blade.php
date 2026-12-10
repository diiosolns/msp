@extends('layouts.app')
@section('title', 'My Dashboard')
@section('content')
@include('dashboard.partials.shell', ['pageTitle' => 'My Dashboard', 'pageDescription' => 'Your loans, savings and applications'])
@endsection
