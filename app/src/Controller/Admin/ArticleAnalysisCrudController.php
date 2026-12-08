<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ArticleAnalysis;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;

use function Symfony\Component\Translation\t;

/**
 * The analyses of the articles, the latest first: what the language model said of each article.
 *
 * @extends AbstractCrudController<ArticleAnalysis>
 */
final class ArticleAnalysisCrudController extends AbstractCrudController
{
    #[\Override]
    public static function getEntityFqcn(): string
    {
        return ArticleAnalysis::class;
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular(t('admin.ai.analysis'))
            ->setEntityLabelInPlural(t('admin.ai.analyses'))
            ->setDefaultSort(['analyzedAt' => 'DESC', 'id' => 'DESC'])
            ->setSearchFields(['article.title', 'suggestedTitle', 'shortAnswer'])
            ->setPaginatorPageSize(50);
    }

    #[\Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)->disable(
            Action::NEW,
            Action::EDIT,
            Action::DELETE,
            Action::BATCH_DELETE,
        );
    }

    #[\Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('analyzedAt')->add('kind')->add('clickbait')->add('question')->add('promptVersion');
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield DateTimeField::new('analyzedAt', t('admin.ai.analyzed_at'));
        yield TextField::new('article.title', t('admin.ai.article'));
        yield UrlField::new('article.url', t('admin.ai.address'))->onlyOnDetail();
        yield TextField::new('article.feed.title', t('admin.ai.feed'));
        yield ChoiceField::new('kind', t('admin.ai.kind'));
        // Not the switch that EasyAdmin shows by default, which would write the row.
        yield BooleanField::new('clickbait', t('admin.ai.clickbait'))->renderAsSwitch(false);
        yield TextField::new('suggestedTitle', t('admin.ai.suggested_title'));
        yield BooleanField::new('question', t('admin.ai.question'))->renderAsSwitch(false);
        yield TextField::new('shortAnswer', t('admin.ai.short_answer'));
        yield TextField::new('model', t('admin.ai.model'))->hideOnIndex();
        yield IntegerField::new('promptVersion', t('admin.ai.prompt_version'))->hideOnIndex();
    }
}
