<?php

declare(strict_types=1);

namespace MageSuite\ContentConstructorFrontend\Plugin\ProductFinder;

class RedirectWhenOnlyOneResultWasFound
{
    public const SEARCH_ORIGIN_PARAM = 'search_origin';
    public const SEARCH_ORIGIN_PRODUCT_FINDER = 'product_finder';

    public function __construct(
        protected \Magento\Catalog\Model\Layer\Resolver $layerResolver,
        protected \Magento\Framework\Controller\ResultFactory $resultFactory
    ) {
    }

    public function afterExecute(\Magento\Catalog\Controller\Category\View $subject, mixed $result): mixed
    {
        if (!$this->customerCameFromProductFinder($subject->getRequest())) {
            return $result;
        }

        if ($subject->getResponse()->isRedirect()) {
            return $result;
        }

        $product = $this->getOnlyFoundProduct();

        if ($product === null) {
            return $result;
        }

        $redirect = $this->resultFactory->create(\Magento\Framework\Controller\ResultFactory::TYPE_REDIRECT);
        $redirect->setUrl($product->getProductUrl());

        return $redirect;
    }

    protected function customerCameFromProductFinder(\Magento\Framework\App\RequestInterface $request): bool
    {
        return $request->getParam(self::SEARCH_ORIGIN_PARAM) === self::SEARCH_ORIGIN_PRODUCT_FINDER;
    }

    protected function getOnlyFoundProduct(): ?\Magento\Catalog\Model\Product
    {
        $productCollection = $this->layerResolver->get()->getProductCollection();

        if ((int)$productCollection->getCurPage() !== 1 || $productCollection->getSize() !== 1) {
            return null;
        }

        $product = $productCollection->getFirstItem();

        return $product->getId() ? $product : null;
    }
}
