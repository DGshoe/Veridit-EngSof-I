<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * OpenAPI 3 root definition: info, server, security scheme, reusable schemas
 * and responses. Operations are documented on the controllers.
 */
#[OA\OpenApi(openapi: '3.0.0')]
#[OA\Info(
    version: '1.0.0',
    title: 'Veridit — Identity Service API',
    description: "Cadastro, autenticação (JWT) e perfis de usuários do Veridit (REQ01–REQ04).\n\n"
        ."**Como autenticar:** faça `POST /api/v1/auth/login`, copie o `access_token` e clique em **Authorize** "
        ."(cole só o token, sem o prefixo `Bearer`). O token vale 15 minutos; renove com `POST /api/v1/auth/refresh` "
        ."em até 7 dias após o login.\n\n"
        .'Localmente a API roda em HTTP; em produção real deve ficar atrás de HTTPS (ADR-001).',
)]
#[OA\Server(url: '/', description: 'Servidor atual')]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'JWT',
    description: 'Access token JWT obtido em /api/v1/auth/login.',
)]
#[OA\Tag(name: 'Saúde', description: 'Disponibilidade da API')]
#[OA\Tag(name: 'Autenticação', description: 'Cadastro, login, logout e renovação de token')]
#[OA\Tag(name: 'Senha', description: 'Recuperação e redefinição de senha')]
#[OA\SecurityScheme(
    securityScheme: 'serviceToken',
    type: 'apiKey',
    in: 'header',
    name: 'X-Service-Token',
    description: 'Token entre serviços (IDENTITY_SERVICE_TOKEN). Só para Commerce/Evidence; nunca para o front-end.',
)]
#[OA\Tag(name: 'Usuários', description: 'Consultas de usuários')]
#[OA\Tag(name: 'Organizações', description: 'Perfil de organização e vínculos por cargo (ADR-013)')]
#[OA\Tag(name: 'Convites', description: 'Entrada de usuários já cadastrados em uma organização (ADR-013)')]
#[OA\Tag(name: 'Interno', description: 'Contratos entre serviços (X-Service-Token)')]

// ---- Schemas -------------------------------------------------------------

#[OA\Schema(
    schema: 'User',
    description: 'Usuário. O CPF é sempre mascarado e a senha nunca é retornada.',
    required: ['id', 'name', 'email', 'cpf', 'type', 'status'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid', example: '01a1c567-3767-70b9-8963-b66b74b46d7b'),
        new OA\Property(property: 'name', type: 'string', example: 'Maria Souza'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'maria@exemplo.com'),
        new OA\Property(property: 'cpf', type: 'string', description: 'CPF mascarado', example: '***.982.247-**'),
        new OA\Property(property: 'type', type: 'string', enum: ['advogado', 'comum', 'admin'], example: 'advogado'),
        new OA\Property(property: 'oab', type: 'string', nullable: true, description: 'Número/UF (só advogados)', example: '123456/BA'),
        new OA\Property(property: 'status', type: 'string', enum: ['ativo', 'bloqueado'], example: 'ativo'),
        new OA\Property(property: 'last_login_at', type: 'string', format: 'date-time', nullable: true, example: '2026-11-10T12:20:45+00:00'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2026-11-10T12:20:38+00:00'),
    ],
)]
#[OA\Schema(
    schema: 'TokenResponse',
    required: ['access_token', 'token_type', 'expires_in', 'user'],
    properties: [
        new OA\Property(property: 'access_token', type: 'string', example: 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...'),
        new OA\Property(property: 'token_type', type: 'string', example: 'bearer'),
        new OA\Property(property: 'expires_in', type: 'integer', description: 'Validade do token em segundos', example: 900),
        new OA\Property(property: 'user', ref: '#/components/schemas/User'),
    ],
)]
#[OA\Schema(
    schema: 'ValidationError',
    required: ['message', 'errors'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Os dados enviados são inválidos.'),
        new OA\Property(
            property: 'errors',
            type: 'object',
            description: 'Mensagens por campo',
            additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string')),
            example: ['cpf' => ['CPF inválido.']],
        ),
    ],
)]
#[OA\Schema(
    schema: 'Error',
    required: ['message'],
    properties: [new OA\Property(property: 'message', type: 'string', example: 'Não autenticado.')],
)]
#[OA\Schema(
    schema: 'Message',
    required: ['message'],
    properties: [new OA\Property(property: 'message', type: 'string')],
)]
#[OA\Schema(
    schema: 'Organization',
    description: 'Organização (ADR-013). `my_role` é o cargo do usuário logado.',
    required: ['id', 'name', 'status'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid', example: '01a1c600-0000-7000-8000-000000000001'),
        new OA\Property(property: 'name', type: 'string', example: 'Souza & Lima Advogados'),
        new OA\Property(property: 'cnpj', type: 'string', nullable: true, description: 'Formatado. Nulo só em organizações criadas antes do campo existir.', example: '11.222.333/0001-81'),
        new OA\Property(property: 'status', type: 'string', enum: ['ativa', 'desativada'], example: 'ativa'),
        new OA\Property(property: 'my_role', type: 'string', enum: ['proprietario', 'administrador', 'membro'], nullable: true, example: 'proprietario'),
        new OA\Property(property: 'members_count', type: 'integer', example: 3),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2026-12-07T12:00:00+00:00'),
        new OA\Property(property: 'deactivated_at', type: 'string', format: 'date-time', nullable: true, example: null),
    ],
)]
#[OA\Schema(
    schema: 'Member',
    description: 'Membro de uma organização. O e-mail de outros membros vem mascarado.',
    properties: [
        new OA\Property(property: 'user', properties: [
            new OA\Property(property: 'id', type: 'string', format: 'uuid'),
            new OA\Property(property: 'name', type: 'string', example: 'João Lima'),
            new OA\Property(property: 'email', type: 'string', example: 'j***@exemplo.com'),
        ], type: 'object'),
        new OA\Property(property: 'role', type: 'string', enum: ['proprietario', 'administrador', 'membro'], example: 'membro'),
        new OA\Property(property: 'joined_at', type: 'string', format: 'date-time'),
    ],
)]
#[OA\Schema(
    schema: 'Invitation',
    description: 'Convite para uma organização.',
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'organization', properties: [
            new OA\Property(property: 'id', type: 'string', format: 'uuid'),
            new OA\Property(property: 'name', type: 'string', example: 'Souza & Lima Advogados'),
        ], type: 'object'),
        new OA\Property(property: 'role', type: 'string', enum: ['administrador', 'membro'], example: 'membro'),
        new OA\Property(property: 'status', type: 'string', enum: ['pendente', 'aceito', 'recusado', 'cancelado', 'expirado'], example: 'pendente'),
        new OA\Property(property: 'invited_user', properties: [
            new OA\Property(property: 'id', type: 'string', format: 'uuid'),
            new OA\Property(property: 'name', type: 'string', example: 'João Lima'),
            new OA\Property(property: 'email', type: 'string', example: 'j***@exemplo.com'),
        ], type: 'object'),
        new OA\Property(property: 'invited_by', properties: [
            new OA\Property(property: 'id', type: 'string', format: 'uuid'),
            new OA\Property(property: 'name', type: 'string', example: 'Maria Souza'),
        ], type: 'object'),
        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'responded_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ],
)]
#[OA\Schema(
    schema: 'PaginationMeta',
    required: ['current_page', 'per_page', 'total', 'last_page'],
    properties: [
        new OA\Property(property: 'current_page', type: 'integer', example: 1),
        new OA\Property(property: 'per_page', type: 'integer', example: 15),
        new OA\Property(property: 'total', type: 'integer', example: 42),
        new OA\Property(property: 'last_page', type: 'integer', example: 3),
    ],
)]

// ---- Reusable responses ----------------------------------------------------

#[OA\Response(
    response: 'Unauthorized',
    description: 'Não autenticado: token ausente, inválido, expirado, revogado (logout) ou emitido antes da última troca de senha.',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Não autenticado.']),
)]
#[OA\Response(
    response: 'Forbidden',
    description: 'Perfil sem permissão para o recurso, ou usuário bloqueado ("Usuário bloqueado. Entre em contato com o suporte.").',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Acesso negado.']),
)]
#[OA\Response(
    response: 'NotFound',
    description: 'Recurso não encontrado.',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Recurso não encontrado.']),
)]
#[OA\Response(
    response: 'ValidationFailed',
    description: 'Dados inválidos.',
    content: new OA\JsonContent(ref: '#/components/schemas/ValidationError'),
)]
#[OA\Response(
    response: 'TooManyRequests',
    description: 'Limite de tentativas excedido. Veja o cabeçalho Retry-After.',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Muitas tentativas. Tente novamente em instantes.']),
)]
final class ApiSpec {}
