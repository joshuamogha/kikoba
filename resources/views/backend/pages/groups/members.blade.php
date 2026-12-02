@extends('backend.index')
@section('page_title', $group->name.' · Members')

@section('content')
  @include('backend.partials.group-tabs')

  <member-list :group-id="{{ $group->id }}"></member-list>
@endsection
