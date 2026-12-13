<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Reusable OpenAPI schemas referenced by the API controllers.
 * This class holds documentation only and is never instantiated.
 */
#[OA\Schema(
    schema: 'Category',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Electronics'),
        new OA\Property(property: 'products_count', type: 'integer', example: 12, description: 'Active (not deleted) products. Only included on category endpoints'),
    ],
)]
#[OA\Schema(
    schema: 'CategoryInput',
    required: ['name'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 100, example: 'Electronics'),
    ],
)]
#[OA\Schema(
    schema: 'Product',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Wireless Mouse'),
        new OA\Property(property: 'sku', type: 'string', nullable: true, example: 'MOU-001'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Ergonomic 2.4GHz mouse'),
        new OA\Property(property: 'image_url', type: 'string', format: 'uri', nullable: true, example: 'http://localhost:8000/storage/products/abc123.jpg'),
        new OA\Property(property: 'price', type: 'string', example: '49.90', description: 'Decimal as string to avoid float rounding'),
        new OA\Property(property: 'stock', type: 'integer', example: 120),
        new OA\Property(property: 'low_stock_at', type: 'integer', example: 10, description: 'Counts as low stock at or below this number'),
        new OA\Property(property: 'enabled', type: 'boolean', example: true),
        new OA\Property(property: 'category_id', type: 'integer', example: 1),
        new OA\Property(property: 'category', ref: '#/components/schemas/Category'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ],
)]
#[OA\Schema(
    schema: 'ProductInput',
    required: ['category_id', 'name', 'price', 'stock'],
    properties: [
        new OA\Property(property: 'category_id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Wireless Mouse'),
        new OA\Property(property: 'sku', type: 'string', maxLength: 64, nullable: true, example: 'MOU-001', description: 'Optional product code or barcode, unique in the shop. Letters, digits and - _ . /; saved in capitals'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Ergonomic 2.4GHz mouse'),
        new OA\Property(property: 'price', type: 'number', format: 'float', minimum: 0, example: 49.90),
        new OA\Property(property: 'stock', type: 'integer', minimum: 0, example: 120),
        new OA\Property(property: 'low_stock_at', type: 'integer', minimum: 0, example: 10, description: 'Low stock at or below this number. Optional, default 10'),
        new OA\Property(property: 'enabled', type: 'boolean', example: true),
    ],
)]
#[OA\Schema(
    schema: 'ProductMultipartInput',
    description: 'Same fields as ProductInput, sent as multipart/form-data so an image can be attached. Booleans are sent as 1 or 0.',
    required: ['category_id', 'name', 'price', 'stock'],
    properties: [
        new OA\Property(property: 'category_id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Wireless Mouse'),
        new OA\Property(property: 'sku', type: 'string', maxLength: 64, nullable: true, example: 'MOU-001', description: 'Optional product code or barcode, unique in the shop. Letters, digits and - _ . /; saved in capitals'),
        new OA\Property(property: 'description', type: 'string', nullable: true),
        new OA\Property(property: 'price', type: 'number', format: 'float', minimum: 0, example: 49.90),
        new OA\Property(property: 'stock', type: 'integer', minimum: 0, example: 120),
        new OA\Property(property: 'low_stock_at', type: 'integer', minimum: 0, example: 10, description: 'Low stock at or below this number. Optional, default 10'),
        new OA\Property(property: 'enabled', type: 'integer', enum: [0, 1], example: 1),
        new OA\Property(property: 'image', type: 'string', format: 'binary', description: 'JPG, PNG or WebP, max 2 MB'),
        new OA\Property(property: 'remove_image', type: 'integer', enum: [0, 1], description: 'Updates only: 1 removes the current image'),
        new OA\Property(property: '_method', type: 'string', enum: ['PUT'], description: 'Updates only: send POST with _method=PUT, because PHP does not parse multipart bodies on a real PUT'),
    ],
)]
#[OA\Schema(
    schema: 'StockMovement',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 42),
        new OA\Property(property: 'product_id', type: 'integer', example: 7),
        new OA\Property(property: 'old_stock', type: 'integer', example: 12),
        new OA\Property(property: 'new_stock', type: 'integer', example: 30),
        new OA\Property(property: 'change', type: 'integer', example: 18, description: 'new_stock minus old_stock; negative when stock went down'),
        new OA\Property(property: 'reason', type: 'string', enum: ['created', 'updated', 'imported', 'received', 'sold', 'damaged', 'returned', 'counted'], example: 'received', description: 'updated = edited directly (PATCH/PUT); the last five come from stock adjustments'),
        new OA\Property(property: 'note', type: 'string', nullable: true, example: 'Invoice 1043'),
        new OA\Property(property: 'user', type: 'object', nullable: true, description: 'Null for system changes such as seeding', properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'name', type: 'string', example: 'Admin'),
        ]),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ],
)]
#[OA\Schema(
    schema: 'StockAdjustmentInput',
    required: ['reason', 'quantity'],
    properties: [
        new OA\Property(property: 'reason', type: 'string', enum: ['received', 'sold', 'damaged', 'returned', 'counted'], example: 'received', description: 'received and returned add the quantity; sold and damaged take it away; counted sets stock to the quantity'),
        new OA\Property(property: 'quantity', type: 'integer', minimum: 0, example: 24, description: 'At least 1, except for counted, where 0 means none left'),
        new OA\Property(property: 'note', type: 'string', maxLength: 255, nullable: true, example: 'Invoice 1043'),
    ],
)]
#[OA\Schema(
    schema: 'PaginationMeta',
    properties: [
        new OA\Property(property: 'current_page', type: 'integer', example: 1),
        new OA\Property(property: 'last_page', type: 'integer', example: 4),
        new OA\Property(property: 'per_page', type: 'integer', example: 15),
        new OA\Property(property: 'total', type: 'integer', example: 50),
    ],
)]
#[OA\Schema(
    schema: 'ValidationError',
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'The name field is required.'),
        new OA\Property(property: 'errors', type: 'object', example: ['name' => ['The name field is required.']]),
    ],
)]
#[OA\Response(
    response: 'Unauthenticated',
    description: 'Missing or invalid token',
    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')]),
)]
#[OA\Response(
    response: 'Forbidden',
    description: 'Your role, or this token, does not allow this action',
    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'This action is unauthorized.')]),
)]
#[OA\Response(
    response: 'ValidationFailed',
    description: 'Validation failed',
    content: new OA\JsonContent(ref: '#/components/schemas/ValidationError'),
)]
#[OA\Response(
    response: 'Conflict',
    description: 'The action conflicts with the current state of the resource',
    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'This category still has products. Move or permanently delete them first.')]),
)]
#[OA\Response(
    response: 'NotFound',
    description: 'Resource not found',
    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Resource not found.')]),
)]
final class Schemas {}
