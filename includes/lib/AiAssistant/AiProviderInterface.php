<?php
declare(strict_types=1);

namespace MkNet\AiAssistant;

interface AiProviderInterface
{
    /**
     * Generate an AI reply for a given user message.
     * Returns null if the provider is unavailable or fails, allowing fallback.
     */
    public function generateReply(string $userMessage, ?int $userId = null, array $context = []): ?string;

    /**
     * Get the human-readable identifier of this provider.
     */
    public function getProviderName(): string;

    /**
     * Check if this provider has valid configuration and is operational.
     */
    public function isAvailable(): bool;
}
