<?php

namespace app\models\traits;

trait NormalizedEmailTrait
{
    protected function normalizeEmailAttributes(): void
    {
        if (!$this->hasAttribute('email')) {
            return;
        }

        $normalizedEmail = mb_strtolower(trim((string)$this->getAttribute('email')), 'UTF-8');
        $this->setAttribute('email', $normalizedEmail);

        if ($this->hasAttribute('email_normalized')) {
            $this->setAttribute('email_normalized', $normalizedEmail);
        }
    }
}
