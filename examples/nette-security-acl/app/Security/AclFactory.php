<?php

declare(strict_types=1);

namespace App\Security;

use Nette\Security\Permission;

/**
 * The roles and permissions of the application, the same ones its presenters ask with $user->isAllowed().
 */
final class AclFactory
{
    public static function create(): Permission
    {
        $acl = new Permission();

        $acl->addRole('reader');
        $acl->addRole('editor', 'reader');
        $acl->addRole('chief', 'editor');
        $acl->addRole('admin');

        $acl->addResource('article');

        $acl->allow('reader', 'article', 'view');
        $acl->allow('editor', 'article', 'edit');
        $acl->allow('chief', 'article', ['publish', 'delete']);
        // no resource and no privilege: everything
        $acl->allow('admin');

        return $acl;
    }
}
