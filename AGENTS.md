# MageSuite_ContentConstructorFrontend

## Overview

- Module: `MageSuite_ContentConstructorFrontend`
- Namespace: `MageSuite\ContentConstructorFrontend` (plus `Creativestyle\ContentConstructorFrontendExtension` mapped to `Legacy/`)
- Package: `creativestyle/magesuite-content-constructor-frontend`
- GitLab repo: `magesuite/content-constructor-frontend`
- Project: reusable MageSuite module (core of Content Constructor, "CC")
- Depends on:
  - `MageSuite_ContentConstructorAdmin` (composer only; the admin module sequences this one): `Repository\Xml\ComponentConfigurationToXmlMapper` / `XmlToComponentConfigurationMapper`, which turn the saved JSON into layout XML and back
  - `MageSuite_DynamicDirectives` (composer only): directive pool and `DirectiveApplier` used on all component data
  - `MageSuite_Frontend`, `MageSuite_DailyDeal`, `Magento_Cms`, `Magento_Swatches`, `Smile_ElasticsuiteSwatches`: declared in `module.xml`
  - used but neither declared nor required: `MageSuite_BrandManagement`, `MageSuite_CmsTagManager`, `MageSuite_ProductPositiveIndicators`, `MageSuite_Media`, `MageSuite_ProductTile`, `MageSuite_ThemeHelpers`, `MageSuite_Discount` (composer only), `Smile_ElasticsuiteCatalog`, `Smile_ElasticsuiteVirtualCategory`
  - theme-creativeshop: all component JS and SCSS, the `component_hidden_classes` and `breakpoints` view vars, `Magento_Catalog/templates/product/list.phtml` (uses `Helper/TeaserCss.php`)
- Admin config: MageSuite tab, section `cc_frontend_extension`
- ACL: `MageSuite_ContentConstructorFrontend::content_constructor`
- Config reader: `Helper/Configuration.php`, `Helper/Configuration/Instagram.php`, `Helper/Configuration/ProductImage.php`

## Summary

Storefront side of Content Constructor: renders the components saved by `magesuite-content-constructor-admin` as JSON (`content_constructor_content`) on CMS pages, CMS blocks, categories, products and brands, by turning them into layout XML blocks of `Block/Component.php`, which delegates to one block per component type (image teaser, hero carousel, product carousel and grid, mosaic, accordion, daily deal teaser, Instagram feed, product finder, Magento widget and others). It also provides the category grid teasers, a CMS LCP preload image, swatch-based preview images on listings, the Instagram Graph API integration (authorization, daily token refresh, feed), and a hidden components list test page with demo assets. Other MageSuite packages (scheduler, visibility, AI, mobile app, CMS search, backlinks) plug into its `Block\Component` and services.

## Coverage

Read: all of `etc/`, every entry point (controllers, router, observers, plugins, cron, CLI, patches, layouts), `Block/Component.php`, `Block/Component/AbstractComponent.php`, the static block chain, Instagram services, preload image, swatch preview, grid teasers, product finder redirect. Not covered in detail: the per-component models, data providers and templates (`Model/Component/*`, `DataProviders/*`, `view/frontend/templates/component/*`, including product carousel collection building, shoppable image pins, daily deal teaser), `Service/MediaResolver.php`, `Service/UrlResolver.php`, `DataProviders/ComponentsList/*` and the directives in `Model/Directive/`.

## Features

### 1. Rendering pipeline

- Entry: `Block/Component.php` (`Block\Component`), class name `Creativestyle\ContentConstructorFrontendExtension\Block\Component` (alias in `Legacy/Block/Component.php`) written into the layout XML by the admin mapper
- Config: type map in `etc/di.xml`, `Service\ComponentPool` argument `components` (frontend type, e.g. `image-teaser-2`, `static-cms-block`, `product-grid`, to block class)
- Logic:
  - JSON array of `{id, type, section, data}` is mapped to `<referenceContainer name="<section>"><block name="<id>" class="...Block\Component">` with `type` and `data` as arguments
  - `Block\Component::getComponent()` creates the type block with `data` = component `data`; type blocks extend `Block/Component/AbstractComponent.php` and get their model through the `viewModel` di.xml argument
  - `AbstractComponent::toHtml()` renders nothing when `componentVisibility.mobile` and `.desktop` are both false; one side false adds the theme's hidden classes (`Helper/ComponentVisibility.php`)
  - `Plugin/Block/Component/AbstractComponent/ResolveDirectives.php` (`afterGetData` without key, global) applies dynamic directives (`price`, `discountPercentage`, `store`, `block`) to every string in the component data and adds their identities
- Gotchas:
  - block cache: 24 h, key computed in the constructor from the data hash, store, currency, customer group and `HTTP_HOST`; disabled for `content_constructor_preview_view`
  - `_toHtml()` prefixes the HTML with `<!-- last update: <time> -->`; `magesuite-content-constructor-scheduler` reads and strips it, so do not remove it
  - render errors are caught and logged as critical; the component renders empty instead of breaking the page
  - plugins on `Block\Component::toHtml` from other packages: scheduler (sortOrder 10/20), visibility (30)

### 2. Attaching components per entity

- Entry and area per entity:
  - CMS page: `Observer/AddLayoutUpdateToLayoutCacheKey.php`, event `cms_page_render` (global `etc/events.xml`); appends the XML to the page's `layout_update_xml` in memory and adds its md5 to the layout cache key
  - product: `Plugin/Catalog/Helper/Product/AddConstructorContentToLayout.php`, `beforeInitProductLayout` on `Magento\Catalog\Helper\Product\View` (frontend, sortOrder 1, via `Service/LayoutContentUpdateService.php`); cache key from `Observer/Product/AddLayoutUpdateToLayoutCacheKey.php` on `catalog_controller_product_view` (global)
  - category: `Observer/AddConstructorContentToCategoryLayout.php`, `layout_load_before` (frontend), only `catalog_category_view`; `view/frontend/layout/catalog_category_view.xml` adds containers `cc-top` / `cc-bottom` around `columns`
  - brand: `Observer/AddConstructorContentToBrandLayout.php`, `layout_load_before` (frontend), only `brands_index_index`
  - CMS block: `Plugin/Cms/Model/Block/RenderContentConstructorComponents.php`, `aroundGetContent` / `aroundGetIdentities` on `Magento\Cms\Model\Block` (frontend); returns the rendered components instead of the block content and adds their identities to the block
- DB: `db_schema.xml` adds `content_constructor_content` to `cms_page` and `cms_block`, and widens `cms_page.layout_update_xml` and `catalog_product_entity_text.value` / `catalog_category_entity_text.value` to `mediumtext` (large CC JSON); the product/category EAV attribute is created by the admin module
- Gotchas:
  - layout cache key must include the md5 of the generated XML, otherwise different pages share a cached merged layout
  - the brand observer evaluates `MageSuite\BrandManagement\Controller\Index\Index::CURRENT_BRAND` on every frontend `layout_load_before`, before the action check; without `MageSuite_BrandManagement` every page fails
  - `Plugin/Cms/Model/Page/ChangeContentReturnType.php` casts `Page::getContent()` to string (frontend, added for Magento 2.4.5 compatibility, MGS-4691); pages built only with CC can have `null` content
  - `Service/CmsPageRenderer.php` renders components from layout XML outside a request; used by `magesuite-cms-search` (indexer) and `magesuite-cms-product-backlink`

### 3. Category grid teasers

- Entry: `Helper/CategoryGridTeasers.php`, `Block/TeaserCss.php`, `Helper/TeaserCss.php`, blocks `grid.teasers.css` and `category.teasers` inside `category.products.list` (`catalog_category_view.xml`)
- Logic:
  - reads the component of type `magento-product-grid-teasers` in section `grid` from the current category's (or `current_brand`'s) CC content
  - teasers are placed between product tiles with CSS grid; `ViewModel/PaginationViewModel.php` handles pages (`show_teasers_only_on_first_page` false)

### 4. CMS preload image (MGS-5812, MGS-5828, MGS-5800)

- Why: start downloading the first hero image earlier for LCP; do not preload images hidden on the current viewport
- Entry: `ViewModel/CmsPreloadImage.php` + `Service/CmsPreloadImageResolver.php`, block `cms.head.preload.image` in `head.additional` (`cms_page_view.xml`, `cms_index_index.xml`), `image_width` 768
- Config: `cc_frontend_extension/preload_image/enabled`, default `0`
- Logic:
  - first component of `allowedComponents` (`hero-carousel`, `image-teaser-2`, `mosaic`, `etc/frontend/di.xml`) with `data/items/0/image/decoded`, resolved separately for mobile and desktop visibility; one preload entry per breakpoint with a `media` query from the theme's tablet breakpoint
  - images whose dimensions cannot be read are skipped (MGS-5828)

### 5. Swatch preview image on listings (KRA-2479)

- Entry: `Plugin/Catalog/Block/Product/AbstractProduct/ProductImage.php`, `beforeGetImage` on `Magento\Catalog\Block\Product\AbstractProduct` (global, sortOrder 10), `Service/ProductImage/LoadSimpleVariation.php`
- Config: `cc_frontend_extension/swatch_preview_image/enabled`, default `1`
- Logic:
  - configurable products on `catalog_category_view` / `catalogsearch_result_index` only (di.xml `applicableActions`)
  - query params of filterable attributes whose `additional_data` has `update_product_preview_image` = 1 select the child via `Magento\Swatches\Helper\Data::loadVariationByFallback()`, falling back to the first variation with an image
- Gotchas:
  - `etc/di.xml` disables the Magento and Smile plugins named `add_product_object_to_image_data_array`; this plugin replaces them

### 6. Instagram feed component

- Entry: `Model/Component/InstagramFeed.php`, `DataProviders/InstagramFeedDataProvider.php`, `Service/Instagram/GetFeedData.php` (Graph API `v23.0/<user>/media`, 60 s timeout, videos skipped)
- Authorization: admin button `Block/System/Config/Form/Field/AuthorizeInstagramButton.php` -> Instagram OAuth -> `contentconstructor/instagram/authorize` (`Controller/Instagram/Authorize.php`, GET) -> `Service/Instagram/Integration/ProcessAuthorization.php` stores user id, long-lived token and expiry (flag `cc_instagram_access_token`)
- Refresh: cron `refresh_instagram_access_token` (`0 0 * * *`, group `default`) and CLI `instagram:token:refresh`, both via `Service/Instagram/RefreshAccessToken.php`; refreshes only when the token expires within 5 days
- Config: `cc_frontend_extension/instagram_component/client_id`, `client_secret` (encrypted), `user_id`, `access_token` (encrypted, both read-only in admin), `consent_required` (default `0`)
- Gotchas:
  - tokens and user id are written with `WriterInterface` at default scope only, although the fields show on website and store scope
  - feed errors return an empty feed silently; the feed request runs on render, so it is effectively cached by the 24 h component block cache
  - CSP whitelist (`etc/csp_whitelist.xml`): `*.cdninstagram.com` images, Vimeo and Facebook player hosts

### 7. Components list test page (MGS-4734)

- Entry: route `contentconstructor` (`etc/frontend/routes.xml`), `Controller/Components/Index.php`, layout `contentconstructor_components_index.xml` (`Block/ComponentsList.php`, `DataProviders/ComponentsList/*`), short URL via `Controller/ComponentsListShortUrlRouter.php` (RouterList sortOrder 40)
- Config: `cc_frontend_extension/configuration/enable_component_list_page` (no default, so 404), `custom_url` (default `ccci`)
- Logic:
  - `Controller/Components/Image.php` and `Video.php` serve demo files from `assets/creative_components/` (path-traversal checked with `realpath`); `Video.php` answers HTTP range requests, needed by Safari/iOS (MGS-5784)
  - `Setup/Patch/Data/CopyCreativeComponentsImages.php` copies the demo assets to `pub/media` when missing
- Gotchas:
  - the router sends the redirect response itself inside `match()` and then forwards

### 8. Smaller hooks

- `Plugin/Theme/Controller/Result/RemoveDuplicatedCss.php`, `beforeSendResponse` on `Magento\Framework\App\Response\Http` (frontend, no sortOrder): keeps only the first of identical `<link rel="stylesheet">` + `<script>/* defer-ignore */</script>` pairs that `AbstractComponent::getCssOnce()` prints per component instance
- `Plugin/ProductFinder/RedirectWhenOnlyOneResultWasFound.php`, `aroundExecute` on `Magento\Catalog\Controller\Category\View` (global, no sortOrder): redirects to the product when a product finder search (`search_origin`) yields exactly one product; the form posts to `contentconstructor/finder/redirect` (`Controller/Finder/Redirect.php`)
- `Plugin/Magento/Catalog/Model/Indexer/Category/Product/Action/{Full,Rows}/CleanProductsCountCache.php` (global, sortOrder 10, MGS-5795): clean cache tag `products_in_categories_count` of `Helper/Category.php` after the category-product indexer
- `Setup/Patch/Data/SetNewsDatesSearchable.php`: `news_from_date` / `news_to_date` searchable, needed by the `new_products` filter (`Model/Filter/NewProducts.php`)
- `Setup/Patch/Data/CleanInstagramData.php`: re-saves the access token encrypted and deletes old Instagram config paths

## Dead code

No caller found in PHP, XML or PHTML of `vendor/creativestyle` and `app/code`:
- `Api/ComponentSupportInterface.php` and its preference `Config/DefaultComponentSupport.php`
- `Template/Locator.php`
- `DataProviders/NavigationDataProvider.php` (the only reader of `isSortAlphabeticallyEnabled()` in this package; the admin category picker reads it too)
- `DataProviders/ButtonDataProvider.php`
- `etc/config.xml` defaults `instagram_component/access_token_refresh_threshold`, `media_api_url`, `user_id_api_url`, `refresh_access_token_url`: no reader; `CleanInstagramData` deletes three of them from the database

## Known inaccuracies

- `Plugin/ProductFinder/RedirectWhenOnlyOneResultWasFound::customerCameFromProductFinder()` assigns (`=`) instead of comparing, so any non-empty `search_origin` triggers the single-result redirect
- `Helper/Configuration/Instagram::getAccessToken()` / `getClientSecret()` check `empty($this)` instead of the value, so an empty value is passed to `decrypt()`
- `etc/module.xml` lacks the modules listed as "used but neither declared nor required" above; `composer.json` requires only dynamic-directives, discount and content-constructor-admin
- plugins in `etc/frontend/di.xml` (`remove_duplicated_css`, `cms_block_render_content_constructor_components`, `change_content_return_type`) and `redirect_if_one_result` in `etc/di.xml` have no sortOrder
- `README.md` holds only a Confluence link

## Tests

- `Test/Integration/`: `Block\Component`, Magento widget, paragraph and static block rendering, data providers (category links, CMS teaser, daily deal, product carousel, product conditions), grid teasers, brand carousel, directives, CMS block plugin, preload image resolver, Instagram token refresh, product finder URL generator, video teaser
- `Test/Unit/`: slides, pins builder, image teaser, Magento widget, `RemoveDuplicatedCss`, accordion class resolver, Instagram refresh, media and URL resolvers
- `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-content-constructor-frontend/Test/Integration/` (run as in `mgs-cli`)
- Not covered: the per-entity attach observers/plugins, swatch preview, router, video range requests
