<?php

namespace App\Domain\Roles;

use DomainException;

/** Message is a lang key: roles.cannot_delete_system or roles.cannot_delete_in_use. */
class RoleInUseException extends DomainException {}
