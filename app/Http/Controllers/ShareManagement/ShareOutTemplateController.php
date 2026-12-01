<?php

namespace App\Http\Controllers\ShareManagement;

use App\Actions\ShareManagement\ShareOutSettings;
use App\Http\Controllers\Controller;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShareOutTemplateController extends Controller
{
    /**
     * The group's share out template, for its leaders.
     */
    public function show(Group $group): View
    {
        Gate::authorize('manageSettings', $group);

        return view('backend.pages.groups.share-outs.template', ['group' => $group, 'template' => $group->shareOutConfiguration?->settings, 'funds' => ShareOutSettings::funds($group), 'incomeTypes' => ShareOutSettings::incomeTypes($group)]);
    }

    /**
     * Save the template. Share outs already calculated keep the settings they were calculated with.
     */
    public function update(Request $request, Group $group): JsonResponse
    {
        Gate::authorize('manageSettings', $group);

        $settings = ['paid_funds' => [], 'equal_income_categories' => [], ...$request->validate(['settings' => ['required', 'array'], ...ShareOutSettings::rules($group)])['settings']];

        $group->shareOutConfiguration()->updateOrCreate([], ['settings' => $settings, 'saved_by' => $request->user()->id]);

        return response()->json(['message' => 'Template saved.']);
    }
}
