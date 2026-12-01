@extends('backend.index')
@section('page_title', $group->name.' · Share outs')

@section('content')
  @include('backend.partials.group-tabs')

  <share-outs
    :group-id="{{ $group->id }}"
    :funds="{{ Js::from($funds) }}" :income-types="{{ Js::from($incomeTypes) }}" :can-manage="{{ $canManage ? 'true' : 'false' }}"
    :cycles="{{ Js::from($cycles) }}"
    :template="{{ Js::from($template) }}"
    :is-leader="{{ $isLeader ? 'true' : 'false' }}"
  ></share-outs>
@endsection
