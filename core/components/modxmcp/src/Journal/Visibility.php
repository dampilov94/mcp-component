<?php
namespace ModxMCP\Journal;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Integration\GallerySubject;
use ModxMCP\Integration\MiniShop2;

/** Journal metadata follows the read access of the objects it describes. */
final class Visibility {
    const ORDER_KIND = 'ms2_order';
    const ORDER_TOOL = 'invoke';
    // The only informational invoke is the order status change. File tools can record an empty directory.
    private const INFORMATIONAL_KINDS = array(self::ORDER_TOOL => self::ORDER_KIND, 'move_path' => 'file', 'delete_path' => 'file');

    public static function hiddenInformationalTools(array $hiddenKinds): array {
        return array_keys(array_intersect(self::INFORMATIONAL_KINDS, $hiddenKinds));
    }

    public static function hiddenKinds(Context $context): array {
        if ($context->actingUserId() !== null) { return array(); }
        $hidden = array();
        foreach ($context->kinds->all() as $name => $kind) {
            if ($context->kinds->blockReason($kind, $context) !== null) { $hidden[] = $name; }
        }
        if ($context->capabilities->groupBlockReason('files', $context->token) !== null) { $hidden[] = 'file'; }
        if (in_array('resource', $hidden, true) || $context->capabilities->groupBlockReason(MiniShop2::GROUP, $context->token) !== null) {
            $hidden[] = GallerySubject::NAME;
        }
        return $hidden;
    }

    /** Refuse an entire selected undo before using any private summaries or object notes. */
    public static function assertUndoable(Context $context, array $changesets) {
        $kinds = self::hiddenKinds($context);
        $hidden = array_fill_keys($kinds, true);
        if (!$hidden) { return; }
        $hiddenTools = self::hiddenInformationalTools($kinds);
        foreach ($changesets as $changeset) {
            if (in_array($changeset['tool'], $hiddenTools, true) && !$changeset['reversible'] && !$changeset['changes']) {
                throw new ApiException('not_found', 'No accessible changeset for the selected undo.');
            }
            foreach ($changeset['changes'] as $change) {
                if (isset($hidden[$change['kind']])) { throw new ApiException('not_found', 'No accessible changeset for the selected undo.'); }
            }
        }
    }
}
