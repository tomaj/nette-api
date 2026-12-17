<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security;

use Nette\Security\Permission;

/**
 * The ACL of a small newsroom: a reader views articles, an editor also edits them, a chief also publishes them,
 * an admin may do everything.
 */
final class NewsroomPermission extends Permission
{
    public function __construct()
    {
        $this->addRole('reader');
        $this->addRole('editor', 'reader');
        $this->addRole('chief', 'editor');
        $this->addRole('admin');
        $this->addResource('article');
        $this->addResource('report');
        $this->allow('reader', 'article', 'view');
        $this->allow('editor', 'article', 'edit');
        $this->allow('chief', 'article', 'publish');
        $this->allow('admin');
    }
}
