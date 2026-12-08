<?php

declare(strict_types=1);

namespace App\Article\Analysis;

/**
 * What an article is, as the language model reads it.
 */
enum ArticleKind: string
{
    /**
     * The site writes about a subject, without selling anything.
     */
    case Editorial = 'editorial';

    /**
     * A deal, a discount or a product to buy.
     */
    case Promotion = 'promotion';

    /**
     * A selection of products whose links pay the site for each sale.
     */
    case Affiliate = 'affiliate';

    /**
     * A brand paid for the article.
     */
    case Sponsored = 'sponsored';
}
