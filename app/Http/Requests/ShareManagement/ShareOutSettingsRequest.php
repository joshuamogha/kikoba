<?php

namespace App\Http\Requests\ShareManagement;

use App\Actions\ShareManagement\ShareOutSettings;
use App\Models\PaymentManagement\FinancialCycle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Base for calculating and recalculating a share out with chosen settings.
 */
abstract class ShareOutSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('manageShareOuts', $this->route('group'));
    }

    /**
     * The cycle being shared out, or null when the request does not name one of the group's cycles.
     */
    abstract public function cycle(): ?FinancialCycle;

    /**
     * The settings the calculation will use.
     *
     * @return array<string, mixed>|null
     */
    public function settings(): ?array
    {
        $settings = $this->validated('settings');

        // With nothing ticked a list is left out of the validated data.
        return $settings === null ? null : ['paid_funds' => [], 'equal_income_categories' => [], ...$settings];
    }

    /**
     * @return array<string, mixed>
     */
    protected function settingsRules(bool $required): array
    {
        $cycle = $this->cycle();

        if ($cycle === null || (! $required && ! $this->has('settings'))) {
            return [];
        }

        return [
            'settings' => ['required', 'array'],
            'save_as_template' => ['sometimes', 'boolean'],
            ...ShareOutSettings::rules($this->route('group'), $cycle),
        ];
    }

    /**
     * Only leaders enter a surplus by hand, save the group's template, or change who may prepare and approve once a template
     * has said so. Whoever calculates must hold one of the preparer roles.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $group = $this->route('group');
            $settings = $validator->validated()['settings'] ?? $this->cycle()->shareOut?->settings;

            if ($settings === null) {
                $validator->errors()->add('settings', 'Choose the share out settings first.');

                return;
            }

            // Settings saved before funds could be chosen would silently leave the savings out.
            if (array_key_exists('savings_policy', $settings)) {
                $validator->errors()->add('settings', 'The choice of funds to pay out is new. Open Settings and choose them.');

                return;
            }

            $isLeader = $this->user()->can('manageSettings', $group);
            $template = $group->shareOutConfiguration?->settings;

            if (! $isLeader && isset($settings['manual_surplus']) && $this->has('settings')) {
                $validator->errors()->add('settings.manual_surplus', 'Only the group leaders can enter the surplus by hand.');
            }

            if (! $isLeader && $this->boolean('save_as_template')) {
                $validator->errors()->add('save_as_template', 'Only the group leaders can save the template.');
            }

            if (! $isLeader && $template !== null) {
                foreach (ShareOutSettings::APPROVAL as $key) {
                    if ($template[$key] != $settings[$key]) {
                        $validator->errors()->add("settings.{$key}", "Only the group leaders can change this from the group's template.");
                    }
                }
            }

            if (! ShareOutSettings::userHolds($this->user(), $group, ($template ?? $settings)['preparer_roles'])) {
                $validator->errors()->add('settings.preparer_roles', 'Your role may not prepare share outs for this group.');
            }
        }];
    }
}
