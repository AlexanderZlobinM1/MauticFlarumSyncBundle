<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Tests\Unit;

use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadRepository;
use Mautic\LeadBundle\Entity\Tag;
use Mautic\LeadBundle\Entity\TagRepository;
use Mautic\LeadBundle\Model\FieldModel;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumUser;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumSyncException;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncSettings;
use MauticPlugin\MauticFlarumSyncBundle\Storage\SyncStorage;
use MauticPlugin\MauticFlarumSyncBundle\Sync\ContactSynchronizer;
use PHPUnit\Framework\TestCase;

final class ContactSynchronizerTagTest extends TestCase
{
    public function testNoSelectedTagsDoesNotTouchTagRepository(): void
    {
        $lead = $this->lead();
        [$synchronizer, $counter] = $this->synchronizer($lead, []);
        $settings = $this->settings();

        $result = $synchronizer->synchronize($this->user(), $settings, false);

        self::assertSame('unchanged', $result['status']);
        self::assertSame(0, $result['tags_added']);
        self::assertCount(0, $lead->getTags());
        self::assertSame(1, $counter->saveCount);
    }

    public function testSelectedTagsAreAddedAndExistingTagsArePreserved(): void
    {
        $lead = $this->lead();
        $oldTag = $this->tag(6, 'existing-tag');
        $selectedTag = $this->tag(7, 'flarum-import');
        $secondTag = $this->tag(8, 'flarum-members');
        $lead->addTag($oldTag);
        [$synchronizer, $counter] = $this->synchronizer($lead, [$selectedTag, $secondTag]);

        $result = $synchronizer->synchronize($this->user(), $this->settings([7, 8]), false);

        self::assertSame('tagged', $result['status']);
        self::assertSame(2, $result['tags_added']);
        self::assertTrue($lead->getTags()->contains($oldTag));
        self::assertTrue($lead->getTags()->contains($selectedTag));
        self::assertTrue($lead->getTags()->contains($secondTag));
        self::assertSame(1, $counter->saveCount);
    }

    public function testRepeatRunDoesNotAddDuplicateTag(): void
    {
        $lead = $this->lead();
        $selectedTag = $this->tag(7, 'flarum-import');
        $secondTag = $this->tag(8, 'flarum-members');
        [$synchronizer, $counter] = $this->synchronizer($lead, [$selectedTag, $secondTag]);
        $settings = $this->settings([7, 8]);

        $first = $synchronizer->synchronize($this->user(), $settings, false);
        $second = $synchronizer->synchronize($this->user(), $settings, false);

        self::assertSame(2, $first['tags_added']);
        self::assertSame('unchanged', $second['status']);
        self::assertSame(0, $second['tags_added']);
        self::assertCount(2, $lead->getTags());
        self::assertSame(2, $counter->saveCount);
    }

    public function testDeletedConfiguredTagFailsWithoutCreatingOrWritingContact(): void
    {
        $lead = $this->lead();
        [$synchronizer, $counter] = $this->synchronizer($lead, []);

        try {
            $synchronizer->synchronize($this->user(), $this->settings([7]), false);
            self::fail('Expected a deleted-tag exception.');
        } catch (FlarumSyncException $exception) {
            self::assertStringContainsString('no longer exists', $exception->getMessage());
        }

        self::assertSame(0, $counter->saveCount);
    }

    /** @return array{0: ContactSynchronizer, 1: object{saveCount: int}} */
    private function synchronizer(Lead $lead, array $selectedTags): array
    {
        $fieldModel = $this->createMock(FieldModel::class);
        $fieldModel->method('getFieldList')->willReturn(['email' => 'Email']);

        $leadRepository = $this->createMock(LeadRepository::class);
        $leadRepository->method('getLeadsByFieldValue')->willReturn([$lead]);

        $tagRepository = $this->createMock(TagRepository::class);
        $tagRepository->method('getTagById')->willReturnCallback(
            static function (int $tagId) use ($selectedTags): array {
                foreach ($selectedTags as $tag) {
                    if ((int) $tag->getId() === $tagId) {
                        return [$tag->getTag() => $tag];
                    }
                }

                return [];
            }
        );

        $leadModel = $this->createMock(LeadModel::class);
        $leadModel->method('getRepository')->willReturn($leadRepository);
        $leadModel->method('getTagRepository')->willReturn($tagRepository);
        $leadModel->method('saveEntity')->willReturnCallback(static function (): void {});

        $storage = $this->createMock(SyncStorage::class);
        $counter = new \stdClass();
        $counter->saveCount = 0;
        $storage->method('findMapping')->willReturn(null);
        $storage->expects(self::any())->method('saveMapping')->willReturnCallback(function () use ($counter): void {
            ++$counter->saveCount;
        });

        return [new ContactSynchronizer($leadModel, $fieldModel, $storage), $counter];
    }

    private function lead(): Lead
    {
        return (new Lead())->setId(10)->setEmail('user@example.test');
    }

    private function tag(int $id, string $name): Tag
    {
        $tag = $this->createMock(Tag::class);
        $tag->method('getId')->willReturn($id);
        $tag->method('getTag')->willReturn($name);

        return $tag;
    }

    private function user(): FlarumUser
    {
        return new FlarumUser('flarum-1', 'user@example.test', 'Example User', 'example', null);
    }

    private function settings(array $tagIds = []): FlarumSyncSettings
    {
        return FlarumSyncSettings::from([
            'base_url'    => 'https://forum.example.test',
            'auth_method' => 'none',
            'map_email'   => 'email',
            'tag_ids'     => $tagIds,
        ]);
    }
}
