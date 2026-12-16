<?php

declare(strict_types=1);

namespace MageSuite\ContentConstructorFrontend\Test\Integration\Controller\Instagram;

#[\Magento\TestFramework\Fixture\AppArea('frontend')]
class AuthorizeTest extends \Magento\TestFramework\TestCase\AbstractController
{
    protected const AUTHORIZATION_CODE = 'instagram-authorization-code';

    protected ?\PHPUnit\Framework\MockObject\MockObject $processAuthorization;

    public function setUp(): void
    {
        parent::setUp();

        $this->processAuthorization = $this->createMock(\MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\ProcessAuthorization::class);
        $this->_objectManager->addSharedInstance($this->processAuthorization, \MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\ProcessAuthorization::class);
    }

    public function tearDown(): void
    {
        $this->_objectManager->removeSharedInstance(\MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\ProcessAuthorization::class);

        parent::tearDown();
    }

    public function testItDoesNotExchangeCodeWithoutState(): void
    {
        $this->processAuthorization->expects($this->never())->method('execute');

        $this->getRequest()->setParams(['code' => self::AUTHORIZATION_CODE]);
        $this->dispatch('contentconstructor/instagram/authorize');
    }

    public function testItExchangesCodeWithValidState(): void
    {
        $state = $this->_objectManager->get(\MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\StateToken::class)->create();
        $this->processAuthorization->expects($this->once())->method('execute')->with(self::AUTHORIZATION_CODE);

        $this->getRequest()->setParams(['code' => self::AUTHORIZATION_CODE, 'state' => $state]);
        $this->dispatch('contentconstructor/instagram/authorize');
    }
}
