<?php

declare(strict_types=1);

namespace MageSuite\ContentConstructorFrontend\Service\Instagram\Integration;

class StateToken
{
    public const LIFETIME_SECONDS = 900;
    public const SECRET_PREFIX = 'instagram_oauth_state';

    public function __construct(
        protected \Magento\Framework\App\DeploymentConfig $deploymentConfig,
        protected \Magento\Framework\Stdlib\DateTime\DateTime $dateTime
    ) {
    }

    public function create(): string
    {
        $payload = sprintf('%d.%s', $this->dateTime->gmtTimestamp() + self::LIFETIME_SECONDS, bin2hex(random_bytes(16)));

        return sprintf('%s.%s', $payload, $this->sign($payload));
    }

    public function isValid(string $state): bool
    {
        $stateParts = explode('.', $state);

        if (count($stateParts) !== 3) {
            return false;
        }

        [$expiresAt, $nonce, $signature] = $stateParts;

        if (!hash_equals($this->sign(sprintf('%s.%s', $expiresAt, $nonce)), $signature)) {
            return false;
        }

        return (int)$expiresAt >= $this->dateTime->gmtTimestamp();
    }

    protected function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->getSecret());
    }

    protected function getSecret(): string
    {
        $cryptKeys = preg_split('/\s+/', trim((string)$this->deploymentConfig->get('crypt/key')));

        return sprintf('%s:%s', self::SECRET_PREFIX, end($cryptKeys));
    }
}
