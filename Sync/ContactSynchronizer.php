<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Sync;

use DateTimeInterface;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\Tag;
use Mautic\LeadBundle\Model\FieldModel;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumUser;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumSyncException;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncSettings;
use MauticPlugin\MauticFlarumSyncBundle\Storage\SyncStorage;

class ContactSynchronizer
{
    /** @var array<string, bool>|null */
    private ?array $availableFields = null;

    public function __construct(
        private readonly LeadModel $leadModel,
        private readonly FieldModel $fieldModel,
        private readonly SyncStorage $storage,
    ) {
    }

    /** @return array{status: string, contact_id: ?int, hash: string, error: ?string, tag_added: bool} */
    public function synchronize(FlarumUser $user, FlarumSyncSettings $settings, bool $dryRun): array
    {
        $this->validateMapping($settings);
        $tag = $this->configuredTag($settings);
        $sourceValues = $user->toScalarArray();
        $mappedValues = [];
        foreach (FlarumSyncSettings::SOURCE_FIELDS as $sourceField) {
            $alias = $settings->mapping[$sourceField] ?? '';
            if ('' === $alias) {
                continue;
            }
            $value = $sourceValues[$sourceField] ?? null;
            $mappedValues[$alias] = 'lastSeenAt' === $sourceField && is_string($value)
                ? $this->formatDate($value)
                : $value;
        }
        $hash = hash('sha256', json_encode($mappedValues, JSON_THROW_ON_ERROR));

        $matchAlias = $settings->mapping[$settings->matchField] ?? '';
        $matchValue = $sourceValues[$settings->matchField] ?? null;
        if ('' === $matchAlias || null === $matchValue || '' === trim((string) $matchValue)) {
            $error = 'The selected match field is unmapped or empty for this Flarum user.';
            if (!$dryRun) {
                $this->saveMap($user, null, null, 'skipped', $error, false);
            }

            return ['status' => 'skipped', 'contact_id' => null, 'hash' => $hash, 'error' => $error, 'tag_added' => false];
        }

        $savedMap = $this->storage->findMapping($user->id);
        $contact  = null;
        if (null !== $savedMap && null !== $savedMap['mautic_contact_id']) {
            $candidate = $this->leadModel->getEntity((int) $savedMap['mautic_contact_id']);
            $contact   = $candidate instanceof Lead ? $candidate : null;
        }

        if (null === $contact) {
            $matches = $this->leadModel->getRepository()->getLeadsByFieldValue($matchAlias, (string) $matchValue);
            if (count($matches) > 1) {
                $error = 'More than one Mautic contact matched the selected Flarum match field.';
                if (!$dryRun) {
                    $this->saveMap($user, null, $hash, 'ambiguous', $error, false);
                }

                return ['status' => 'ambiguous', 'contact_id' => null, 'hash' => $hash, 'error' => $error, 'tag_added' => false];
            }
            $contact = $matches[0] ?? new Lead();
        }

        $changedValues = [];
        foreach ($mappedValues as $alias => $desired) {
            $current = $contact instanceof Lead && null !== $contact->getId() ? $contact->getFieldValue($alias) : null;
            if ($this->normalize($current) !== $this->normalize($desired)) {
                $changedValues[$alias] = $desired;
            }
        }

        $isNew = null === $contact->getId();
        $tagAlreadyPresent = null !== $tag && $this->hasTag($contact, $tag);
        if (!$isNew && [] === $changedValues && ($tagAlreadyPresent || null === $tag)) {
            if (!$dryRun) {
                $this->saveMap($user, (int) $contact->getId(), $hash, 'unchanged', null, false);
            }

            return ['status' => 'unchanged', 'contact_id' => (int) $contact->getId(), 'hash' => $hash, 'error' => null, 'tag_added' => false];
        }

        $tagAdded = null !== $tag && !$tagAlreadyPresent;
        if (!$dryRun) {
            if ([] !== $changedValues) {
                $this->leadModel->setFieldValues($contact, $changedValues, true, false);
            }
            if ($tagAdded) {
                $contact->addTag($tag);
            }
            if ($isNew || [] !== $changedValues || $tagAdded) {
                $this->leadModel->saveEntity($contact);
            }
            $this->saveMap($user, (int) $contact->getId(), $hash, $isNew ? 'created' : ($tagAdded && [] === $changedValues ? 'tagged' : 'updated'), null, true);
        }

        $status = $isNew ? 'created' : ($tagAdded && [] === $changedValues ? 'tagged' : 'updated');

        return [
            'status'     => $status,
            'contact_id' => null === $contact->getId() ? null : (int) $contact->getId(),
            'hash'       => $hash,
            'error'      => null,
            'tag_added'  => $tagAdded,
        ];
    }

    private function validateMapping(FlarumSyncSettings $settings): void
    {
        if (null !== $this->availableFields) {
            return;
        }
        $this->availableFields = [];
        foreach ($this->fieldModel->getFieldList(false, true, ['isPublished' => true, 'object' => 'lead']) as $alias => $_label) {
            $this->availableFields[(string) $alias] = true;
        }
        foreach ($settings->mapping as $alias) {
            if ('' !== $alias && !isset($this->availableFields[$alias])) {
                throw new FlarumSyncException(sprintf('Configured Mautic contact field "%s" is unavailable or unpublished.', $alias));
            }
        }
    }

    private function configuredTag(FlarumSyncSettings $settings): ?Tag
    {
        if (!$settings->addTag) {
            return null;
        }
        if (null === $settings->tagId) {
            throw new FlarumSyncException('Adding a tag is enabled, but no existing Mautic tag is selected.');
        }

        $tags = $this->leadModel->getTagRepository()->getTagById($settings->tagId);
        foreach ($tags as $tag) {
            if ($tag instanceof Tag && (int) $tag->getId() === $settings->tagId) {
                return $tag;
            }
        }

        throw new FlarumSyncException(sprintf('Configured Mautic tag #%d no longer exists; choose an existing tag or disable tag adding.', $settings->tagId));
    }

    private function hasTag(Lead $contact, Tag $tag): bool
    {
        foreach ($contact->getTags() as $existingTag) {
            if ($existingTag instanceof Tag && (int) $existingTag->getId() === (int) $tag->getId()) {
                return true;
            }
        }

        return false;
    }

    private function saveMap(FlarumUser $user, ?int $contactId, ?string $hash, string $status, ?string $error, bool $synced): void
    {
        $old = $this->storage->findMapping($user->id);
        $now = date('Y-m-d H:i:s');
        $this->storage->saveMapping([
            'flarum_user_id'   => $user->id,
            'mautic_contact_id' => $contactId,
            'last_synced_hash'  => $hash,
            'last_seen_at'      => $user->lastSeenAt?->format('Y-m-d H:i:s'),
            'status'            => $status,
            'first_synced_at'   => $old['first_synced_at'] ?? ($synced ? $now : null),
            'last_synced_at'    => $synced ? $now : ($old['last_synced_at'] ?? null),
            'last_error'        => $error,
            'created_at'        => $old['created_at'] ?? $now,
            'updated_at'        => $now,
        ]);
    }

    private function normalize(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_array($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR);
        }

        return null === $value ? null : trim((string) $value);
    }

    private function formatDate(string $value): string
    {
        try {
            return (new \DateTimeImmutable($value))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            throw new FlarumSyncException('Flarum lastSeenAt could not be normalized.');
        }
    }
}
