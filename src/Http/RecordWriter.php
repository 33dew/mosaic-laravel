<?php

namespace Mosaic\Http;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Mosaic\Fields\Field;
use Throwable;

final class RecordWriter
{
    /**
     * @return array<array-key, mixed>
     */
    public function input(Request $request): array
    {
        if ($request->isJson()) {
            return $request->json()->all();
        }

        return array_replace_recursive($request->request->all(), $request->allFiles());
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function idRules(int $max, bool $allowEmpty = false): array
    {
        return [
            'ids' => [$allowEmpty ? 'present' : 'required', 'array', 'max:'.$max],
            'ids.*' => ['required', 'distinct', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_int($value) && ! is_string($value)) {
                    $fail('The :attribute must be an identifier.');
                }
            }],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<int|string>
     */
    public function ids(array $validated): array
    {
        $ids = [];

        foreach (is_array($validated['ids'] ?? null) ? $validated['ids'] : [] as $id) {
            if (is_int($id) || is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @param  list<Field>  $fields
     * @param  Closure(Field): list<mixed>  $rules
     * @param  array<string, mixed>  $extraRules
     * @return array<string, mixed>
     */
    public function validate(array $input, array $fields, Closure $rules, ?string $wrap = null, array $extraRules = []): array
    {
        $prefix = $wrap === null ? '' : $wrap.'.';
        $ruleset = $extraRules;
        $names = [];

        if ($wrap !== null) {
            $ruleset[$wrap] = ['sometimes', 'array'];
        }

        foreach ($fields as $field) {
            $ruleset[$prefix.$field->attribute] = $rules($field);
            $name = $field->validationAttribute();

            if ($name !== null) {
                $names[$prefix.$field->attribute] = $name;
            }
        }

        $validated = [];

        foreach (Validator::make($input, $ruleset, [], $names)->validate() as $key => $value) {
            $validated[(string) $key] = $value;
        }

        return $validated;
    }

    /**
     * @param  array<array-key, mixed>  $validated
     * @return array<string, mixed>
     */
    public function unwrap(array $validated, string $wrap): array
    {
        $values = $validated[$wrap] ?? [];
        $unwrapped = [];

        foreach (is_array($values) ? $values : [] as $key => $value) {
            $unwrapped[(string) $key] = $value;
        }

        return $unwrapped;
    }

    /**
     * @param  list<Field>  $fields
     * @param  array<string, mixed>  $data
     */
    public function fill(Model $model, array $fields, array $data): void
    {
        foreach ($fields as $field) {
            if (array_key_exists($field->attribute, $data)) {
                $field->fill($model, $data[$field->attribute]);
            }
        }
    }

    /**
     * @param  list<Field>  $fields
     * @param  array<string, mixed>  $data
     */
    public function save(Model $model, array $fields, array $data): void
    {
        try {
            $this->fill($model, $fields, $data);
            $model->getConnection()->transaction(fn (): bool => $model->save());
        } catch (Throwable $exception) {
            foreach ($fields as $field) {
                $field->saveFailed($model);
            }

            throw $exception;
        }

        foreach ($fields as $field) {
            $field->afterSave($model);
        }
    }
}
