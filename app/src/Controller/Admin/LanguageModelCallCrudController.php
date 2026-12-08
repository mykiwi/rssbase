<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\LanguageModelCall;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CodeEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;

use function Symfony\Component\Translation\t;

/**
 * The calls to the language model, the latest first: the search reads the title of the article, the answer and the
 * error, and the page of a call shows its request and its answer in full.
 *
 * @extends AbstractCrudController<LanguageModelCall>
 */
final class LanguageModelCallCrudController extends AbstractCrudController
{
    #[\Override]
    public static function getEntityFqcn(): string
    {
        return LanguageModelCall::class;
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular(t('admin.ai.call'))
            ->setEntityLabelInPlural(t('admin.ai.calls'))
            // The order of the calls, which SQLite reads by the rowid, without going through the table.
            ->setDefaultSort(['id' => 'DESC'])
            ->setSearchFields(['article.title', 'response', 'error'])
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
        return $filters->add('calledAt')->add('origin')->add('attempt')->add('status')->add('durationMs')->add('model');
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield DateTimeField::new('calledAt', t('admin.ai.called_at'));
        yield TextField::new('article.title', t('admin.ai.article'));
        yield UrlField::new('article.url', t('admin.ai.address'))->onlyOnDetail();
        yield TextField::new('article.feed.title', t('admin.ai.feed'));
        yield ChoiceField::new('origin', t('admin.ai.origin'));
        yield IntegerField::new('attempt', t('admin.ai.attempt'));
        yield TextField::new('model', t('admin.ai.model'))->hideOnIndex();
        yield IntegerField::new('promptVersion', t('admin.ai.prompt_version'))->hideOnIndex();
        yield IntegerField::new('status', t('admin.ai.status'));
        yield IntegerField::new('durationMs', t('admin.ai.duration'));
        yield TextField::new('error', t('admin.ai.error'))->setMaxLength(Crud::PAGE_INDEX === $pageName ? 80 : 10_000);
        yield CodeEditorField::new('request', t('admin.ai.request'))
            ->onlyOnDetail()
            ->setLanguage('javascript')
            ->formatValue(self::pretty(...));
        yield CodeEditorField::new('response', t('admin.ai.response'))
            ->onlyOnDetail()
            ->setLanguage('javascript')
            ->formatValue(static fn(mixed $response): string => self::pretty(
                \is_string($response) ? json_decode($response, associative: true) ?? $response : $response,
            ));
    }

    /**
     * JSON indented to be read, or the text as it is when it is no JSON.
     */
    private static function pretty(mixed $value): string
    {
        if (\is_string($value) || null === $value) {
            return (string) $value;
        }

        return (string) json_encode($value, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
