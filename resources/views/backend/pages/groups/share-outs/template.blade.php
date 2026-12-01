@extends('backend.index')
@section('page_title', $group->name.' · Share out template')

@section('content')
  @include('backend.partials.group-tabs')

  <share-out-template :group-id="{{ $group->id }}" :funds="{{ Js::from($funds) }}" :template="{{ Js::from($template) }}"></share-out-template>
@endsection
