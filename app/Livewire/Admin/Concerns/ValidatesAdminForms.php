<?php

namespace App\Livewire\Admin\Concerns;

/** Validation messages in the interface language (Laravel's own are English only). Keyed by rule, with :attribute. */
trait ValidatesAdminForms
{
    protected function formMessages(): array
    {
        return [
            'required' => __('directory.validation.required'),
            'email' => __('directory.validation.email'),
            'unique' => __('directory.validation.unique'),
            'regex' => __('directory.validation.regex'),
            'exists' => __('directory.validation.exists'),
            'in' => __('directory.validation.in'),
            'distinct' => __('directory.validation.distinct'),
            'max.string' => __('directory.validation.max'),
            'min.string' => __('directory.validation.min'),
            'integer' => __('directory.validation.in'),
            'file' => __('directory.validation.file'),
            'mimes' => __('directory.validation.file'),
            'max.file' => __('directory.validation.file_max'),
        ];
    }
}
