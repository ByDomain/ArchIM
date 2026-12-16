<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Http;

use ArchIM\DemoApp\Http\ProductsController;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Routing\AttributeRouteControllerLoader;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/** A definition's id is the client's text (`TEXT`): any text, slashes too, has its page and its publication. */
final class ProductRoutesTest extends TestCase
{
    #[Test]
    public function a_definition_with_a_slash_in_its_id_has_a_page(): void
    {
        self::assertSame('/products/office/pen-100', new UrlGenerator($this->routes(), new RequestContext())->generate('product', ['productId' => 'office/pen-100']));
        self::assertSame(['productId' => 'office/pen-100', '_route' => 'product'], $this->match('GET', '/products/office/pen-100'));
    }

    #[Test]
    public function a_definition_with_a_slash_in_its_id_is_published(): void
    {
        self::assertSame('/products/office/pen-100/publication', new UrlGenerator($this->routes(), new RequestContext())->generate('product_publish', ['productId' => 'office/pen-100']));
        self::assertSame(['productId' => 'office/pen-100', '_route' => 'product_publish'], $this->match('POST', '/products/office/pen-100/publication'));
    }

    #[Test]
    public function the_form_of_a_new_product_type_is_not_a_definition(): void
    {
        self::assertSame('product_new', $this->match('GET', '/products/new')['_route']);
        self::assertSame('product_define', $this->match('POST', '/products/new')['_route']);
    }

    /** @return array<string, mixed> */
    private function match(string $method, string $path): array
    {
        $parameters = new UrlMatcher($this->routes(), new RequestContext(method: $method))->match($path);
        unset($parameters['_controller']);

        return $parameters;
    }

    private function routes(): RouteCollection
    {
        return new AttributeRouteControllerLoader()->load(ProductsController::class);
    }
}
