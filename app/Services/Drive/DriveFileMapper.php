<?php

declare(strict_types=1);

namespace App\Services\Drive;

use Google\Service\Drive\DriveFile;

final class DriveFileMapper
{
    public const FOLDER_MIME = 'application/vnd.google-apps.folder';

    public const FILE_FIELDS = 'id,name,mimeType,size,parents,modifiedTime,createdTime,webViewLink,iconLink,'
        . 'thumbnailLink,md5Checksum,starred,shared,ownedByMe,owners(emailAddress),trashed,'
        . 'shortcutDetails(targetId,targetMimeType),permissions(type,role,allowFileDiscovery)';

    /**
     * @param string|null $rootFolderId ID folder root akun (dari alias "root"),
     *                                  agar parent root-level dipetakan ke "root".
     * @return array<string, mixed>
     */
    public static function normalize(DriveFile $file, ?string $rootFolderId = null): array
    {
        $owners = $file->getOwners() ?? [];
        $ownerEmail = isset($owners[0]) ? $owners[0]->getEmailAddress() : null;
        $shortcut = $file->getShortcutDetails();
        $parents = $file->getParents() ?? [];
        $parentId = $parents !== [] ? (string) $parents[0] : null;

        if ($parentId !== null && $rootFolderId !== null && $rootFolderId !== '' && $parentId === $rootFolderId) {
            $parentId = 'root';
        }

        $permissions = $file->getPermissions();
        $isPublic = null;
        $publicRole = null;

        if (is_array($permissions)) {
            $isPublic = false;
            foreach ($permissions as $permission) {
                if ($permission->getType() === 'anyone') {
                    $isPublic = true;
                    $publicRole = $permission->getRole();
                    break;
                }
            }
        }

        return [
            'file_id' => (string) $file->getId(),
            'parent_id' => $parentId,
            'parents' => $parents,
            'name' => (string) $file->getName(),
            'mime_type' => (string) $file->getMimeType(),
            'size' => $file->getSize() !== null ? (int) $file->getSize() : null,
            'is_trashed' => (bool) $file->getTrashed(),
            'is_starred' => (bool) $file->getStarred(),
            'is_shared' => (bool) $file->getShared(),
            'is_public' => $isPublic,
            'public_role' => $publicRole,
            'owned_by_me' => $file->getOwnedByMe() === null ? null : (bool) $file->getOwnedByMe(),
            'owner_email' => $ownerEmail,
            'modified_time' => $file->getModifiedTime(),
            'created_time' => $file->getCreatedTime(),
            'web_view_link' => $file->getWebViewLink(),
            'icon_link' => $file->getIconLink(),
            'thumbnail_link' => $file->getThumbnailLink(),
            'mime_shortcut' => $shortcut?->getTargetMimeType(),
        ];
    }

    public static function isFolder(string $mimeType): bool
    {
        return $mimeType === self::FOLDER_MIME;
    }

    public static function isGoogleNative(string $mimeType): bool
    {
        return str_starts_with($mimeType, 'application/vnd.google-apps.');
    }

    public static function exportMime(string $sourceMime, bool $forPreview): string
    {
        if ($forPreview) {
            if ($sourceMime === 'application/vnd.google-apps.drawing') {
                return 'image/png';
            }

            return 'application/pdf';
        }

        return match ($sourceMime) {
            'application/vnd.google-apps.document' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.google-apps.spreadsheet' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.google-apps.presentation' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/vnd.google-apps.drawing' => 'image/png',
            default => 'application/pdf',
        };
    }

    public static function exportExtension(string $mime): string
    {
        return match ($mime) {
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'image/png' => 'png',
            default => 'pdf',
        };
    }
}
