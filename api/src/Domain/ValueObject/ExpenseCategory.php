<?php

namespace App\Domain\ValueObject;

enum ExpenseCategory: string
{
    case Production = 'production';
    case Fixed = 'fixed';
    case Material = 'material';
    case ResearchAndInnovation = 'research_innovation';
}
