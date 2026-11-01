<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TestResponse::macro(
            'assertApiValidationErrors',
            function (array|string $fields): TestResponse {
                $this->assertUnprocessable();

                $errors = $this->json('errors');
                Assert::assertIsArray($errors);

                $sources = array_column($errors, 'source');

                foreach ((array) $fields as $field) {
                    Assert::assertContains(
                        $field,
                        $sources,
                        "Expected a validation error for [{$field}].",
                    );
                }

                return $this;
            },
        );
    }
}
