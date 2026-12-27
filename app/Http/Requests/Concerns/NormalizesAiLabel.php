<?php

namespace App\Http\Requests\Concerns;

trait NormalizesAiLabel
{
    /**
     * Multipart clients send booleans as "true"/"false", which Laravel's boolean rule rejects.
     */
    protected function normalizeAiLabel(): void
    {
        $value = $this->input('is_ai_generated');

        if (is_string($value) && in_array(strtolower($value), ['true', 'false'], true)) {
            $this->merge(['is_ai_generated' => strtolower($value) === 'true']);
        }
    }
}
