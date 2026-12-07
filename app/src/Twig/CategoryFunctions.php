<?php

declare(strict_types=1);

namespace App\Twig;

use App\Subscription\CategorySpellings;
use App\Subscription\Subscription;
use Twig\Attribute\AsTwigFunction;

final class CategoryFunctions
{
    /**
     * @param list<Subscription> $subscriptions
     *
     * @return array<array-key, string> the categories of these subscriptions, by folded name, in alphabetical order
     */
    #[AsTwigFunction('categories_of')]
    public static function of(array $subscriptions): array
    {
        return CategorySpellings::of($subscriptions);
    }
}
