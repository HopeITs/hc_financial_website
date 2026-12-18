<?php

namespace App\Services\Budget;

use RuntimeException;

/** A budget decision or budget version that the rules refuse, with a message the person can read. */
class BudgetDecisionException extends RuntimeException {}
