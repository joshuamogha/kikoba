@extends('backend.index')
@section('page_title', $group->name.' · Share out payouts')

@section('content')
  @include('backend.partials.group-tabs')

  <share-out-payout-tracking :group-id="{{ $group->id }}"></share-out-payout-tracking>
@endsection
