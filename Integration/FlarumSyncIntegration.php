<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Integration;

use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumClient;
use Mautic\CoreBundle\Form\Type\YesNoButtonGroupType;
use Mautic\LeadBundle\Field\FieldsWithUniqueIdentifier;
use Mautic\LeadBundle\Model\CompanyModel;
use Mautic\LeadBundle\Model\DoNotContact;
use Mautic\LeadBundle\Model\FieldModel;
use Mautic\LeadBundle\Model\LeadModel;
use Mautic\PluginBundle\Integration\AbstractIntegration;
use Mautic\PluginBundle\Model\IntegrationEntityModel;
use Mautic\CoreBundle\Helper\CacheStorageHelper;
use Mautic\CoreBundle\Helper\EncryptionHelper;
use Mautic\CoreBundle\Helper\PathsHelper;
use Mautic\CoreBundle\Model\NotificationModel;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormBuilder;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class FlarumSyncIntegration extends AbstractIntegration
{
    public const NAME = 'FlarumSync';

    public function __construct(
        EventDispatcherInterface $eventDispatcher,
        CacheStorageHelper $cacheStorageHelper,
        EntityManagerInterface $entityManager,
        RequestStack $requestStack,
        RouterInterface $router,
        TranslatorInterface $translator,
        LoggerInterface $logger,
        EncryptionHelper $encryptionHelper,
        LeadModel $leadModel,
        CompanyModel $companyModel,
        PathsHelper $pathsHelper,
        NotificationModel $notificationModel,
        FieldModel $fieldModel,
        IntegrationEntityModel $integrationEntityModel,
        DoNotContact $doNotContact,
        FieldsWithUniqueIdentifier $fieldsWithUniqueIdentifier,
    ) {
        parent::__construct(
            $eventDispatcher,
            $cacheStorageHelper,
            $entityManager,
            $requestStack,
            $router,
            $translator,
            $logger,
            $encryptionHelper,
            $leadModel,
            $companyModel,
            $pathsHelper,
            $notificationModel,
            $fieldModel,
            $integrationEntityModel,
            $doNotContact,
            $fieldsWithUniqueIdentifier,
        );
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getDisplayName(): string
    {
        return 'Flarum → Mautic contacts';
    }

    public function getDescription(): string
    {
        return 'Import Flarum users into Mautic contacts with resumable, idempotent batches.';
    }

    public function getAuthenticationType(): string
    {
        return 'none';
    }

    public function getPriority(): int
    {
        return 40;
    }

    /** @return list<string> */
    public function getSecretKeys(): array
    {
        return ['flarum_token'];
    }

    /** @return array<string, string> */
    public function getRequiredKeyFields(): array
    {
        return [];
    }

    /** @return array<string, array<string, string>> */
    public function getFormAreas(): array
    {
        return [
            'auth' => [
                'label'       => 'mautic.integration.auth',
                'description' => 'Flarum API URL and authentication.',
            ],
            'features' => [
                'label'       => 'mautic.integration.features',
                'description' => 'Timeout, retries and bounded pagination.',
            ],
            'mapping' => [
                'label'       => 'Flarum field mapping',
                'description' => 'Choose existing Mautic contact fields; no fields are created automatically.',
            ],
        ];
    }

    /** @param FormBuilder|Form $builder @param array<string, mixed> $data */
    public function appendToForm(&$builder, $data, $formArea): void
    {
        // AbstractIntegration renders this area as the encrypted API-key
        // section under the legacy Mautic plugin integration form.
        if ('keys' === $formArea || 'auth' === $formArea) {
            $builder->add('base_url', TextType::class, [
                'label'    => 'Flarum base URL',
                'required' => true,
                'data'     => (string) ($data['base_url'] ?? ''),
                'attr'     => [
                    'class'       => 'form-control',
                    'placeholder' => 'https://forum.example.test',
                    'title'       => $this->translator->trans('flarum_sync.base_url.help'),
                ],
            ]);
            $builder->add('auth_method', ChoiceType::class, [
                'label'    => 'Authentication method',
                'required' => true,
                'data'     => (string) ($data['auth_method'] ?? 'api_key'),
                'choices'  => [
                    'Flarum API key'   => 'api_key',
                    'Flarum access token' => 'access_token',
                    'No authentication (public fields only)' => 'none',
                ],
                'attr' => [
                    'class' => 'form-control',
                    'title' => $this->translator->trans('flarum_sync.auth_method.help'),
                ],
            ]);
            $builder->add('flarum_token', PasswordType::class, [
                'label'    => 'Flarum API key or access token',
                'required' => false,
                'mapped'   => true,
                'data'     => '',
                'attr'     => [
                    'class'        => 'form-control',
                    'autocomplete' => 'new-password',
                    'title'        => $this->translator->trans('flarum_sync.token.help'),
                ],
            ]);
        }

        if ('features' === $formArea) {
            $builder->add('timeout', IntegerType::class, [
                'label'    => 'HTTP timeout (seconds)',
                'required' => true,
                'data'     => (int) ($data['timeout'] ?? 20),
                'attr'     => [
                    'class' => 'form-control',
                    'min'   => 1,
                    'max'   => 300,
                    'title' => $this->translator->trans('flarum_sync.timeout.help'),
                ],
            ]);
            $builder->add('verify_tls', YesNoButtonGroupType::class, [
                'label' => 'Verify TLS certificates',
                'data'  => $this->toBool($data['verify_tls'] ?? true),
                'attr'  => ['title' => $this->translator->trans('flarum_sync.verify_tls.help')],
            ]);
            $builder->add('retries', IntegerType::class, [
                'label'    => 'Retries for transport/429/5xx errors',
                'required' => true,
                'data'     => (int) ($data['retries'] ?? 3),
                'attr'     => [
                    'class' => 'form-control',
                    'min'   => 0,
                    'max'   => 10,
                    'title' => $this->translator->trans('flarum_sync.retries.help'),
                ],
            ]);
            $builder->add('page_size', IntegerType::class, [
                'label'    => 'Flarum page size',
                'required' => true,
                'data'     => min((int) ($data['page_size'] ?? 50), FlarumClient::MAX_PAGE_SIZE),
                'attr'     => [
                    'class' => 'form-control',
                    'min'   => 1,
                    'max'   => FlarumClient::MAX_PAGE_SIZE,
                    'title' => $this->translator->trans('flarum_sync.page_size.help'),
                ],
            ]);
            $builder->add('batch_size', IntegerType::class, [
                'label'    => 'Run limit / batch size',
                'required' => true,
                'data'     => (int) ($data['batch_size'] ?? 50),
                'attr'     => [
                    'class' => 'form-control',
                    'min'   => 1,
                    'max'   => 500,
                    'title' => $this->translator->trans('flarum_sync.batch_size.help'),
                ],
            ]);
            $builder->add('tag_ids', ChoiceType::class, [
                'label'    => 'flarum_sync.tag.label',
                'required' => false,
                'choices'  => $this->tagChoices(),
                'multiple' => true,
                'data'     => $this->tagIds($data),
                'attr'     => [
                    'class' => 'form-control',
                    'title' => $this->translator->trans('flarum_sync.tag.help'),
                ],
            ]);
        }

        if ('features' === $formArea || 'mapping' === $formArea) {
            $choices = $this->fieldChoices();
            $builder->add('match_field', ChoiceType::class, [
                'label'    => 'Flarum field used for first Mautic match',
                'required' => true,
                'data'     => (string) ($data['match_field'] ?? 'email'),
                'choices'  => [
                    'email'       => 'email',
                    'displayName' => 'displayName',
                    'username'    => 'username',
                    'lastSeenAt'  => 'lastSeenAt',
                ],
                'attr' => [
                    'class' => 'form-control',
                    'title' => $this->translator->trans('flarum_sync.match_field.help'),
                ],
            ]);
            foreach (FlarumSyncSettings::SOURCE_FIELDS as $sourceField) {
                $key = 'map_'.$sourceField;
                $builder->add($key, ChoiceType::class, [
                    'label'       => 'Flarum '.$sourceField.' → Mautic contact field',
                    'required'    => false,
                    'placeholder' => '— not mapped —',
                    'choices'     => $choices,
                    'data'        => array_key_exists($key, $data)
                        ? (string) $data[$key]
                        : $this->defaultMapping($sourceField, $choices),
                    'attr'        => [
                        'class' => 'form-control',
                        'title' => $this->translator->trans('flarum_sync.mapping.help'),
                    ],
                ]);
            }
        }
    }

    public function getFormNotes($section): array|string
    {
        if ('custom' === $section) {
            return [
                'custom'     => true,
                'template'   => '@MauticFlarumSync/Integration/footer.html.twig',
                'parameters' => [
                    'dashboard_url' => $this->router->generate('mautic_flarum_sync_index'),
                ],
            ];
        }

        return parent::getFormNotes($section);
    }

    public function getFormSettings(): array
    {
        return [
            'requires_callback'      => false,
            'requires_authorization' => false,
        ];
    }

    public function getSyncSettings(): FlarumSyncSettings
    {
        $featureSettings = $this->getIntegrationSettings()->getFeatureSettings();

        return FlarumSyncSettings::from(array_merge($this->getKeys(), is_array($featureSettings) ? $featureSettings : []));
    }

    /** @return array<string, string> */
    private function fieldChoices(): array
    {
        $fields = $this->fieldModel->getFieldList(false, true, ['isPublished' => true, 'object' => 'lead']);
        $choices = [];
        foreach ($fields as $alias => $label) {
            $choices[sprintf('%s (%s)', (string) $label, (string) $alias)] = (string) $alias;
        }

        return $choices;
    }

    /** @return array<string, int> */
    private function tagChoices(): array
    {
        $choices = [];
        foreach ($this->leadModel->getTagRepository()->getSimpleList(null, [], 'tag', 'id') as $tag) {
            if (!is_array($tag) || !is_numeric($tag['value'] ?? null)) {
                continue;
            }
            $id    = (int) $tag['value'];
            $label = trim((string) ($tag['label'] ?? ''));
            if ($id > 0 && '' !== $label) {
                $choices[sprintf('%s (#%d)', $label, $id)] = $id;
            }
        }

        return $choices;
    }

    /** @param array<string, mixed> $data @return list<int> */
    private function tagIds(array $data): array
    {
        $rawIds = $data['tag_ids'] ?? null;
        if (!is_array($rawIds)) {
            $rawIds = [];
        }

        $ids = [];
        foreach ($rawIds as $rawId) {
            if (is_numeric($rawId) && (int) $rawId > 0) {
                $ids[(int) $rawId] = (int) $rawId;
            }
        }

        return array_values($ids);
    }

    /** @param array<string, string> $choices */
    private function defaultMapping(string $sourceField, array $choices): string
    {
        $preferred = [
            'email'       => ['email'],
            'displayName' => ['firstname'],
            'username'    => ['nickname', 'username'],
            'lastSeenAt'  => ['last_seen_at', 'lastseenat'],
        ][$sourceField] ?? [];

        foreach ($preferred as $alias) {
            if (in_array($alias, $choices, true)) {
                return $alias;
            }
        }

        return '';
    }

    private function toBool(mixed $value): bool
    {
        return is_bool($value) ? $value : in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }
}
