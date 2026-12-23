<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Console\Command;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as Routes;
use stdClass;

/**
 * Writes docs/openapi.json from the code. Adds what the generator cannot see: our
 * problem+json error shape and the permission and plan module each route demands.
 * CI runs this and fails on any difference. Needs a migrated database.
 */
final class ExportOpenApi extends Command
{
    protected $signature = 'openapi:export {--path=../docs/openapi.json}';

    protected $description = 'Export the OpenAPI document used by the CI drift check';

    public function handle(Generator $generator): int
    {
        /** @var array<string, mixed> $document */
        $document = json_decode((string) json_encode($generator(Scramble::getGeneratorConfig('default'))), true);
        $routes = collect(Routes::getRoutes()->getRoutes());

        foreach ($document['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                /** @var Route|null $route */
                $route = $routes->first(static fn (Route $r): bool => $r->uri() === 'api/v1'.$path
                    && in_array(strtoupper($method), $r->methods(), true));

                foreach ($route?->gatherMiddleware() ?? [] as $middleware) {
                    if (is_string($middleware) && preg_match('/^(permission|feature):(.+)$/', $middleware, $match) === 1) {
                        $operation['x-'.$match[1]] = $match[2];
                    }
                }

                foreach ($operation['responses'] as $status => $response) {
                    if ((int) $status >= 400) {
                        $operation['responses'][$status] = ['$ref' => '#/components/responses/Problem'];
                    }
                }

                $document['paths'][$path][$method] = $operation;
            }
        }

        $string = ['type' => 'string'];
        $document['components']['responses'] = ['Problem' => [
            'description' => 'Error. `code` is stable; `title` and `detail` are localised.',
            'content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]],
        ]];
        $document['components']['schemas']['Problem'] = [
            'type' => 'object',
            'required' => ['type', 'code', 'title', 'status', 'detail', 'instance', 'correlation_id'],
            'properties' => [
                'type' => ['type' => 'string', 'format' => 'uri'], 'code' => $string, 'title' => $string,
                'status' => ['type' => 'integer'], 'detail' => $string, 'instance' => $string,
                'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => $string]],
                'correlation_id' => $string,
            ],
        ];

        // Free-form maps, which PHP array types cannot tell apart from lists.
        $settings = ['type' => 'object', 'additionalProperties' => true, 'description' => 'Setting key to value, e.g. `school_day.start`.'];
        $limit = ['type' => ['integer', 'null'], 'description' => 'null means no limit.'];
        $document['components']['schemas']['UpdateSettingsRequest']['properties']['settings'] = [...$settings, 'minProperties' => 1];
        $document['components']['schemas']['PlanResource']['properties']['limits'] = [
            'type' => 'object', 'properties' => ['students' => $limit, 'staff' => $limit, 'branches' => $limit],
        ];

        foreach (['get', 'put'] as $method) {
            $document['paths']['/school/settings'][$method]['responses']['200']['content']['application/json']['schema']['properties']['data'] = $settings;
        }

        File::put(base_path((string) $this->option('path')), json_encode(self::keepEmptySchemas($document), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->info('Exported '.count($document['paths']).' paths.');

        return self::SUCCESS;
    }

    /** Decoding turned every empty schema `{}` into `[]`, which is not valid OpenAPI. */
    private static function keepEmptySchemas(mixed $node): mixed
    {
        if (! is_array($node)) {
            return $node;
        }

        foreach ($node as $key => $value) {
            $node[$key] = $value === [] && in_array($key, ['items', 'schema', 'additionalProperties'], true)
                ? new stdClass
                : self::keepEmptySchemas($value);
        }

        return $node;
    }
}
