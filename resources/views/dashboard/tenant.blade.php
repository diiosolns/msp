@extends('layouts.app')
@section('title', 'Institution Overview')
@section('content')
@include('dashboard.partials.shell', ['pageTitle' => 'Institution Overview', 'pageDescription' => 'All branches, lending, savings, collections and accounting'])
@endsection
