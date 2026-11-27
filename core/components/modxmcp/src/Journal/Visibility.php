<?php
namespace ModxMCP\Journal;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Integration\GallerySubject;
use ModxMCP\Integration\MiniShop2;

/** Journal metadata follows the read access of the objects it describes. */
final class Visibility {
    const ORDER_KIND = 'ms2_order';
    // The only informational invoke is the order status change. Its legacy entries have no object row.
    const ORDER_TOOL = 'invoke';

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
        $hidden = array_fill_keys(self::hiddenKinds($context), true);
        if (!$hidden) { return; }
        foreach ($changesets as $changeset) {
            if (isset($hidden[self::ORDER_KIND]) && $changeset['tool'] === self::ORDER_TOOL && !$changeset['reversible'] && !$changeset['changes']) {
                throw new ApiException('not_found', 'No accessible changeset for the selected undo.');
            }
            foreach ($changeset['changes'] as $change) {
                if (isset($hidden[$change['kind']])) { throw new ApiException('not_found', 'No accessible changeset for the selected undo.'); }
            }
        }
    }
}
