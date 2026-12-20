@extends('errors.layout')
@section('code', '503')
@section('title', "We'll be back shortly")
@section('message', "The shop is being updated. Please try again in a few minutes.")
@section('links')
    <a href="{{ url('/') }}">Try again</a>
@endsection
