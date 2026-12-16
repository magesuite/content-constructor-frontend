<?php

declare(strict_types=1);

namespace MageSuite\ContentConstructorFrontend\Controller\Instagram;

class Authorize implements \Magento\Framework\App\Action\HttpGetActionInterface
{
    public function __construct(
        protected \Magento\Framework\App\RequestInterface $request,
        protected \Magento\Framework\Controller\Result\RedirectFactory $redirectFactory,
        protected \MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\ProcessAuthorization $authorizationService,
        protected \MageSuite\ContentConstructorFrontend\Service\Instagram\Integration\StateToken $stateToken,
        protected \Psr\Log\LoggerInterface $logger
    ) {
    }

    public function execute(): \Magento\Framework\Controller\Result\Redirect
    {
        $code = (string)$this->request->getParam('code');
        $code = rtrim($code, '#_');

        if (empty($code)) {
            return $this->redirectFactory->create()->setPath('/');
        }

        if (!$this->stateToken->isValid((string)$this->request->getParam('state'))) {
            $this->logger->warning('Instagram authorization was rejected: the state parameter is missing, invalid or expired.');

            return $this->redirectFactory->create()->setPath('/');
        }

        try {
            $this->authorizationService->execute($code);
        } catch (\Exception $e) {
            $this->logger->error(sprintf('Exception when authorizing instagram: %s', $e->getMessage()));
        }

        return $this->redirectFactory->create()->setPath('/');
    }
}
