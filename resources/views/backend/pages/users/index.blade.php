@extends('backend.index')
@section('page_title', 'Users')

@section('content')
  <user-list :groups="{{ Js::from($groups) }}"></user-list>
@endsection
