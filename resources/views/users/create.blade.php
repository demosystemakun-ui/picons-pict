@extends('layouts.app')

@section('title', 'Add User')
@section('page-title', 'Master Data - Add User')

@section('content')
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6 max-w-3xl">
    <form action="{{ route('users.store') }}" method="POST">
        @include('users._form')
    </form>
</div>
@endsection