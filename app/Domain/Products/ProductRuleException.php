<?php

namespace App\Domain\Products;

use DomainException;

/** getMessage() is a lang key (products.errors.*). */
class ProductRuleException extends DomainException {}
