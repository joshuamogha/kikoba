@extends('backend.index')
@section('page_title', 'Members')

@section('content')
  <member-list :groups="{{ Js::from($groups) }}"></member-list>
@endsection
