<?php

namespace App\Access;

/**
 * Every action that can be allowed or refused, and the roles the app starts with.
 * The roles themselves are kept in roles.json in the private data folder, where admins
 * with "roles.manage" can change them; these defaults fill it the first time.
 */
final class Permissions
{
    /** permission => what it allows, in plain words for the roles screen */
    public const ALL = [
        'dashboard.view' => 'See the admin dashboard',
        'pages.edit' => 'Edit pages, sections and templates',
        'pages.publish' => 'Publish pages and restore older versions',
        'menus.edit' => 'Edit menus',
        'media.upload' => 'Upload images and videos',
        'site.edit' => 'Change site settings and SEO',
        'legal.edit' => 'Edit and publish the legal pages (terms, privacy, cookies)',
        'tickets.view' => 'Read every support ticket',
        'tickets.reply' => 'Reply to tickets and change their status',
        'enquiries.view' => 'Read enquiries',
        'enquiries.reply' => 'Reply to enquiries and change their status',
        'registrations.view' => 'See sign-ups',
        'registrations.approve' => 'Approve or decline sign-ups',
        'invoices.view' => 'See every invoice',
        'invoices.manage' => 'Create, issue, mark paid and void invoices; manage products and billing details',
        'transactions.view' => 'See transaction history',
        'users.manage' => 'Add staff and give people roles',
        'roles.manage' => 'Change what each role may do',
        'api_keys.manage' => 'Issue and revoke API keys for the MCP connector and forms',
        'own.account' => 'Use their own account screen',
        'own.invoices' => 'See invoices addressed to them',
        'own.tickets' => 'See and update their own support tickets',
    ];

    /** Roles every install starts with. "super_admin" always has every permission. */
    public const DEFAULT_ROLES = [
        'super_admin' => ['name' => 'Super admin', 'staff' => true, 'locked' => true, 'permissions' => ['*']],
        'admin' => ['name' => 'Admin', 'staff' => true, 'permissions' => [
            'dashboard.view', 'pages.edit', 'pages.publish', 'menus.edit', 'media.upload', 'site.edit',
            'tickets.view', 'tickets.reply', 'enquiries.view', 'enquiries.reply',
            'registrations.view', 'registrations.approve', 'invoices.view', 'invoices.manage',
            'transactions.view', 'users.manage', 'api_keys.manage', 'legal.edit',
        ]],
        'editor' => ['name' => 'Editor', 'staff' => true, 'permissions' => [
            'dashboard.view', 'pages.edit', 'pages.publish', 'menus.edit', 'media.upload', 'site.edit',
        ]],
        'support' => ['name' => 'Support', 'staff' => true, 'permissions' => [
            'dashboard.view', 'tickets.view', 'tickets.reply', 'enquiries.view', 'enquiries.reply', 'registrations.view',
        ]],
        'finance' => ['name' => 'Finance', 'staff' => true, 'permissions' => [
            'dashboard.view', 'invoices.view', 'invoices.manage', 'transactions.view',
        ]],
        'employee' => ['name' => 'Employee', 'staff' => false, 'permissions' => ['own.account', 'own.invoices', 'own.tickets']],
        'business' => ['name' => 'Business customer', 'staff' => false, 'permissions' => ['own.account', 'own.invoices', 'own.tickets']],
    ];
}
