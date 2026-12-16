<?php

declare(strict_types=1);

namespace MageSuite\ContentConstructorFrontend\Test\Integration\Service\Instagram\Integration;

class StateTokenTest extends \PHPUnit\Framework\TestCase
{
    protected const CURRENT_TIMESTAMP = 1700000000;

    protected ?\Magento\Framework\ObjectManagerInterface $objectManager;

    public function setUp(): void
    {
        $this->objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
    }

    public function testItAcceptsCreatedStateWithinLifetime(): void
    {
        $state = $this->createStateToken(self::CURRENT_TIMESTAMP)->create();
        $validatingStateToken = $this->createStateToken(self::CURRENT_TIMESTAMP + \MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\StateToken::LIFETIME_SECONDS);

        $this->assertTrue($validatingStateToken->isValid($state));
    }

    public function testItRejectsExpiredState(): void
    {
        $state = $this->createStateToken(self::CURRENT_TIMESTAMP)->create();
        $validatingStateToken = $this->createStateToken(self::CURRENT_TIMESTAMP + \MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\StateToken::LIFETIME_SECONDS + 1);

        $this->assertFalse($validatingStateToken->isValid($state));
    }

    public function testItRejectsStateWithExtendedExpiry(): void
    {
        $stateToken = $this->createStateToken(self::CURRENT_TIMESTAMP);
        [$expiresAt, $nonce, $signature] = explode('.', $stateToken->create());
        $forgedState = sprintf('%d.%s.%s', (int)$expiresAt + 3600, $nonce, $signature);

        $this->assertFalse($stateToken->isValid($forgedState));
    }

    protected function createStateToken(int $currentTimestamp): \MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\StateToken
    {
        $dateTime = $this->createMock(\Magento\Framework\Stdlib\DateTime\DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn($currentTimestamp);

        return $this->objectManager->create(\MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\StateToken::class, ['dateTime' => $dateTime]);
    }
}
