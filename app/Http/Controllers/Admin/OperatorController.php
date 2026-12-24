<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\PageController;
use App\Support\Operator;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Angaben der Schule: Name, Anschrift und Kontakte für Impressum und Datenschutz. */
final class OperatorController
{
    public function __construct(private readonly Settings $settings) {}

    public function edit(): Response
    {
        return Inertia::render('admin/operator', [
            'fields' => array_map(function (string $field): array {
                $definition = $this->settings->definition('operator.'.$field);

                return ['key' => $field, 'label' => $definition->label, 'hint' => $definition->hint, 'max' => $definition->max];
            }, Operator::FIELDS),
            'values' => Operator::data(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (Operator::FIELDS as $field) {
            $rules[$field] = ['nullable', 'string', 'max:'.$this->settings->definition('operator.'.$field)->max];
        }
        $values = [];
        foreach ($request->validate($rules) as $field => $value) {
            $values['operator.'.$field] = trim((string) $value);
        }
        $this->settings->set($values, PageController::user($request)->id);

        return back()->with('status', 'Gespeichert.');
    }
}
