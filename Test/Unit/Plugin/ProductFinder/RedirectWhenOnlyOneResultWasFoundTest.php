<?php

declare(strict_types=1);

namespace MageSuite\ContentConstructorFrontend\Test\Unit\Plugin\ProductFinder;

class RedirectWhenOnlyOneResultWasFoundTest extends \PHPUnit\Framework\TestCase
{
    protected const PRODUCT_URL = 'https://example.com/product.html';

    protected ?\PHPUnit\Framework\MockObject\MockObject $resultFactory;
    protected ?\PHPUnit\Framework\MockObject\MockObject $originalResult;
    protected ?\MageSuite\ContentConstructorFrontend\Plugin\ProductFinder\RedirectWhenOnlyOneResultWasFound $plugin;

    protected function setUp(): void
    {
        $this->resultFactory = $this->createMock(\Magento\Framework\Controller\ResultFactory::class);
        $this->originalResult = $this->createMock(\Magento\Framework\View\Result\Page::class);
        $this->plugin = new \MageSuite\ContentConstructorFrontend\Plugin\ProductFinder\RedirectWhenOnlyOneResultWasFound($this->getLayerResolverWithOneProduct(), $this->resultFactory);
    }

    public function testItRedirectsToProductWhenProductFinderFoundOneProduct(): void
    {
        $redirect = $this->createMock(\Magento\Framework\Controller\Result\Redirect::class);
        $redirect->expects($this->once())->method('setUrl')->with(self::PRODUCT_URL);
        $this->resultFactory->method('create')->with(\Magento\Framework\Controller\ResultFactory::TYPE_REDIRECT)->willReturn($redirect);

        $result = $this->plugin->afterExecute($this->getCategoryViewController('product_finder'), $this->originalResult);

        $this->assertSame($redirect, $result);
    }

    public function testItDoesNotRedirectWhenSearchOriginIsNotProductFinder(): void
    {
        $this->resultFactory->expects($this->never())->method('create');

        $result = $this->plugin->afterExecute($this->getCategoryViewController('other_origin'), $this->originalResult);

        $this->assertSame($this->originalResult, $result);
    }

    protected function getCategoryViewController(string $searchOrigin): \Magento\Catalog\Controller\Category\View
    {
        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->method('getParam')->with('search_origin')->willReturn($searchOrigin);

        $response = $this->createMock(\Magento\Framework\App\Response\Http::class);
        $response->method('isRedirect')->willReturn(false);

        $controller = $this->createMock(\Magento\Catalog\Controller\Category\View::class);
        $controller->method('getRequest')->willReturn($request);
        $controller->method('getResponse')->willReturn($response);

        return $controller;
    }

    protected function getLayerResolverWithOneProduct(): \Magento\Catalog\Model\Layer\Resolver
    {
        $product = $this->createMock(\Magento\Catalog\Model\Product::class);
        $product->method('getId')->willReturn(1);
        $product->method('getProductUrl')->willReturn(self::PRODUCT_URL);

        $productCollection = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        $productCollection->method('getCurPage')->willReturn(1);
        $productCollection->method('getSize')->willReturn(1);
        $productCollection->method('getFirstItem')->willReturn($product);

        $layer = $this->createMock(\Magento\Catalog\Model\Layer::class);
        $layer->method('getProductCollection')->willReturn($productCollection);

        $layerResolver = $this->createMock(\Magento\Catalog\Model\Layer\Resolver::class);
        $layerResolver->method('get')->willReturn($layer);

        return $layerResolver;
    }
}
