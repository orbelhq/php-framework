<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Http\Input;

/**
 * Validates input against route rules and keeps only the declared fields.
 */
final class Validator
{
    /**
     * @param array<mixed> $data
     * @param array<string, string> $rules
     *
     * @throws ValidationException when at least one field is invalid
     */
    public function validate(array $data, array $rules): Input
    {
        $errors = [];
        $valid = [];

        foreach ($rules as $field => $fieldRules) {
            $messages = $this->validateField($data, $field, Rule::parse($fieldRules));

            if ($messages !== []) {
                $errors[$field] = $messages;
            } elseif (array_key_exists($field, $data)) {
                $valid[$field] = $data[$field];
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return new Input($valid);
    }

    /**
     * @param array<mixed> $data
     * @param list<Rule> $rules
     *
     * @return list<string>
     */
    private function validateField(array $data, string $field, array $rules): array
    {
        $names = array_map(static fn(Rule $rule): string => $rule->name, $rules);
        $present = array_key_exists($field, $data);
        $value = $data[$field] ?? null;

        if (!$present || $value === null || $value === '') {
            return $this->missingMessage($names, $field, $present, $value);
        }

        $messages = [];

        foreach ($rules as $rule) {
            $message = $rule->check($value);

            if ($message !== null) {
                $messages[] = sprintf('The %s field %s.', $field, $message);
            }
        }

        return $messages;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function missingMessage(array $names, string $field, bool $present, mixed $value): array
    {
        $nullAllowed = $value === null && $present && in_array('nullable', $names, true);

        if (in_array('required', $names, true) && !$nullAllowed) {
            return [sprintf('The %s field is required.', $field)];
        }

        return [];
    }
}
