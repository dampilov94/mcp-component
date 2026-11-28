<?php
namespace ModxMCP\Kind;

use ModxMCP\ApiException;
use ModxMCP\Auth\Scope;
use ModxMCP\Context;
use ModxMCP\Draft\DraftStore;
use ModxMCP\Draft\ProductDraft;
use ModxMCP\Draft\Drafts;
use ModxMCP\Integration\GalleryOperations;
use ModxMCP\Integration\MiniShop2;
use ModxMCP\Integration\MiniShop2Gallery;
use ModxMCP\Integration\RedirectorRename;
use ModxMCP\Integration\Migx;
use ModxMCP\Schema;
use ModxMCP\Write\Transaction;

final class ResourceKind extends Kind {
    /** More descendants than this cannot be changed in one call. */
    const CASCADE_LIMIT = 1000;

    public function name() { return 'resource'; }

    public function label() { return 'Resource (page)'; }

    public function modelClass() { return 'modResource'; }

    public function group() { return 'resources'; }

    public function writeScope() { return Scope::CONTENT; }

    public function nameField() { return 'pagetitle'; }

    public function uniqueNames() { return false; }

    public function duplicateOverrides($source) {
        // A copied schedule would publish the copy by itself later. Children are not copied, so the copy is not a container either.
        return array('published' => false, 'isfolder' => false, 'pub_date' => '', 'unpub_date' => '', 'alias' => '', 'uri' => '', 'uri_override' => false)
            + parent::duplicateOverrides($source);
    }

    public function processorPath() { return 'resource/'; }

    /** Resources are moved to the trash, not removed. */
    public function deleteProcessor() { return 'delete'; }

    // Without syncsite the resource processors skip the cache refresh.
    public function processorExtras($op) {
        return array('syncsite' => 1, 'clearCache' => 1);
    }

    public function eventNames() {
        return array(
            'before_save' => 'OnBeforeDocFormSave', 'save' => 'OnDocFormSave',
            'before_delete' => 'OnBeforeDocFormDelete', 'delete' => 'OnDocFormDelete', 'param' => 'resource',
        );
    }

    public function managerEvents() {
        return array(
            // After-only events: the resource is compared with the journal (undelete also looks at the descendants).
            'OnResourceUndelete' => array('role' => 'touch', 'cascade' => 'undelete'),
            'OnDocPublished' => array('role' => 'touch'),
            'OnDocUnPublished' => array('role' => 'touch'),
            // Many resources at once: params nodes (sort), ids (trash).
            'OnResourceBeforeSort' => array('role' => 'before_sort'),
            'OnResourceSort' => array('role' => 'sort'),
            'OnBeforeEmptyTrash' => array('role' => 'before_trash'),
            'OnEmptyTrash' => array('role' => 'trash'),
        );
    }

    public function searchColumns() {
        return array('pagetitle', 'alias', 'longtitle');
    }

    public function defaultSort() {
        return array(array('parent', 'ASC'), array('menuindex', 'ASC'), array('id', 'ASC'));
    }

    private $listDraftLinks = null;

    public function listColumns(array $fields): ?array {
        // class_key hydrates resource subtypes. Product draft markers need properties.
        return array_values(array_unique(array_merge(array('id', 'class_key', 'properties'), array_map(array($this, 'column'), $fields))));
    }

    public function prepareList(Context $context, array $objects, array $fields) {
        $this->listDraftLinks = array();
        try {
            $ids = array_map(array($this, 'keyOf'), $objects);
            $this->listDraftLinks = (new DraftStore($context->modx))->listLinks($ids);
        } catch (\Throwable $e) { /* Keep list reads usable when draft markers are unavailable. */ }
    }

    public function finishList() { $this->listDraftLinks = null; }

    public function fields() {
        $bool = function ($description, $list = false) {
            return array('type' => 'boolean', 'description' => $description) + ($list ? array('list' => true) : array());
        };
        return array(
            'id'            => array('type' => 'integer', 'list' => true, 'read_only' => true),
            'pagetitle'     => array('type' => 'string', 'list' => true, 'required' => true, 'description' => 'Title.'),
            'longtitle'     => array('type' => 'string'),
            'description'   => array('type' => 'string'),
            'introtext'     => array('type' => 'string', 'description' => 'Summary.'),
            'menutitle'     => array('type' => 'string'),
            'alias'         => array('type' => 'string', 'list' => true, 'description' => 'URL segment.'),
            'uri'           => array('type' => 'string', 'list' => true, 'description' => 'Full URL path. Generated from the aliases unless uri_override is on.'),
            'uri_override'  => $bool('Freeze uri at the given value.'),
            'parent'        => array('type' => 'integer', 'list' => true, 'description' => 'Parent resource id, 0 for the top level.'),
            'context_key'   => array('type' => 'string', 'list' => true),
            'template'      => array('type' => 'integer', 'list' => true, 'description' => 'Template id, 0 for none.'),
            'content'       => array('type' => 'string', 'code' => true, 'description' => 'Page content (HTML with MODX tags).'),
            'published'     => $bool('Visible on the site.', true),
            'deleted'       => array('type' => 'boolean', 'list' => true, 'read_only' => true, 'description' => 'In the trash. Changed with modx_delete and modx_undo.'),
            'hidemenu'      => $bool('Hidden from menus.'),
            'isfolder'      => $bool('Container.', true),
            'menuindex'     => array('type' => 'integer', 'description' => 'Order among siblings.'),
            'richtext'      => $bool('Edited with the rich text editor.'),
            'searchable'    => $bool('Included in site search.'),
            'cacheable'     => $bool('Output may be cached.'),
            'class_key'     => array('type' => 'string', 'list' => true, 'description' => 'Resource class, e.g. modDocument, modWebLink, msProduct.'),
            'content_type'  => array('type' => 'integer', 'description' => 'Content type id.'),
            'link_attributes' => array('type' => 'string'),
            'pub_date'      => array('type' => 'string', 'format' => 'datetime', 'description' => 'Publish automatically at this time.'),
            'unpub_date'    => array('type' => 'string', 'format' => 'datetime', 'description' => 'Unpublish automatically at this time.'),
            'publishedon'   => array('type' => 'string', 'format' => 'datetime', 'derived' => true),
            'createdon'     => array('type' => 'string', 'format' => 'datetime', 'derived' => true),
            'editedon'      => array('type' => 'string', 'format' => 'datetime', 'derived' => true),
        );
    }

    // ---- drafts (see Draft\Drafts) ----

    private function drafts() {
        return $this->context !== null ? new DraftStore($this->context->modx) : null;
    }

    public function operations() {
        $confirm = Schema::bool('Really do it. Without it only the plan is returned.');
        $price = array('type' => 'number', 'minimum' => 0, 'maximum' => ProductDraft::MAX_PRICE);
        return array(
            'create_draft' => array(
                'description' => 'Make an unpublished draft of a modDocument page or miniShop2 product. A page draft copies its TV values and has a preview URL. '
                    . 'A product draft is a hidden document with the editorial text, and prices can be staged separately. One open draft per original.',
                'read_only' => false, 'needs_object' => true, 'check_open' => false, 'input' => Schema::obj(), 'handler' => 'opCreateDraft', 'preflight' => 'planCreateDraft'),
            ProductDraft::STAGE_OP => array(
                'description' => 'Stage price and/or old_price in a miniShop2 shadow draft by its draft_id. The current product prices change when the draft is applied. Returns staged_prices.',
                'read_only' => false, 'needs_object' => true, 'input' => Schema::obj(array('price' => $price, 'old_price' => $price)),
                'handler' => 'opStageProductPrices', 'preflight' => 'planStageProductPrices'),
            'apply_draft' => array(
                'description' => 'Put a draft on its live page (call it on the page or on the draft). Without confirm: true it returns what would change on the page: field values (content as a line diff), TV values, and original_changed (the page was edited after the draft was made, with the changed fields). '
                    . 'Confirmed, it copies pagetitle, longtitle, description, introtext, content, menutitle, link_attributes, template, richtext and all TV values of the draft onto the page (alias, parent, published and schedule stay), removes the draft and records one changeset: modx_undo brings back the old page and the draft. '
                    . 'For a product, the plan shows price changes and apply saves edited text and explicitly staged prices. '
                    . 'If the original changed after the draft was made, the confirmed call is refused with revision_conflict unless force: true. A resource open in the manager is refused like any write.',
                'read_only' => false, 'needs_object' => true, 'plan' => 'planApplyDraft', 'handler' => 'opApplyDraft',
                'input' => Schema::obj(array('confirm' => $confirm))),
            'discard_draft' => array(
                'description' => 'Throw a draft away (call it on the page or on the draft); the live page is untouched. Without confirm: true it returns the plan. Reversible with modx_undo.',
                'read_only' => false, 'needs_object' => true, 'check_open' => false, 'plan' => 'planDiscardDraft', 'handler' => 'opDiscardDraft',
                'input' => Schema::obj(array('confirm' => $confirm))),
            'list_drafts' => array(
                'description' => 'Every open draft with its original, author, timestamps and preview URL. Flags changes to the original and whether the draft is published or scheduled. Takes no id.',
                'read_only' => true, 'needs_object' => false, 'input' => Schema::obj(), 'handler' => 'opListDrafts'),
            'list_gallery' => array(
                'description' => 'List a miniShop2 product’s root gallery images in rank and ID order. Returns total and images with stored URLs and available thumbnails.',
                'read_only' => true, 'needs_object' => true, 'handler' => 'opListGallery',
                'input' => Schema::obj(array(
                    'limit' => Schema::int('Page size. Default: ' . MiniShop2Gallery::DEFAULT_LIMIT . '.', array('minimum' => 1, 'maximum' => MiniShop2Gallery::MAX_LIMIT)),
                    'offset' => Schema::int('Skip images from the start. Default: 0.', array('minimum' => 0)),
                ))),
            'upload_gallery_image' => array(
                'description' => 'Upload a JPEG or PNG to the product’s local gallery with thumbnails and file-level undo.',
                'read_only' => false, 'needs_object' => true, 'handler' => 'opUploadGalleryImage', 'preflight' => 'planUploadGalleryImage',
                'input' => Schema::obj(array(
                    'filename' => Schema::str('A simple JPEG or PNG basename.'),
                    'content_base64' => Schema::str('Image bytes encoded as base64, without a data URL.'),
                ), array('filename', 'content_base64'))),
            'delete_gallery_image' => array(
                'description' => 'Plan or confirm deletion of a gallery image and its thumbnails. Undo restores the original bytes.',
                'read_only' => false, 'needs_object' => true, 'handler' => 'opDeleteGalleryImage', 'plan' => 'planDeleteGalleryImage',
                'input' => Schema::obj(array(
                    'image_id' => Schema::int('Original image ID from list_gallery.', array('minimum' => 1)), 'confirm' => $confirm,
                ), array('image_id'))),
            RedirectorRename::OP => array(
                'description' => 'Rename a published leaf page and preserve its old address through an exact Redirector rule. Requires admin and friendly URLs.',
                'read_only' => false, 'needs_object' => true, 'handler' => 'opRenameWithRedirect', 'preflight' => 'planRenameWithRedirect',
                'without_redirector_tracker' => true,
                'input' => Schema::obj(array(
                    'alias' => Schema::str('One alias segment.', array('minLength' => 1, 'maxLength' => RedirectorRename::MAX_ALIAS, 'pattern' => '^[\pL\pN_-]+$')),
                    'expected_revision' => Schema::str('Revision from modx_get.', array('pattern' => '^[a-f0-9]{64}$')),
                ), array('alias'))),
        );
    }

    public function opCreateDraft(Context $context, Transaction $tx, $object, array $args): array {
        return Drafts::create($this, $context, $tx, $object, $args);
    }

    public function planRenameWithRedirect(Context $context, $object, array $args) {
        return RedirectorRename::preview($this, $context, $object, $args);
    }

    public function opRenameWithRedirect(Context $context, Transaction $tx, $object, array $args) {
        return RedirectorRename::rename($this, $context, $tx, $object, $args);
    }

    public function planCreateDraft(Context $context, $object, array $args): array {
        return Drafts::planCreate($context, $object);
    }

    public function planStageProductPrices(Context $context, $object, array $args): array {
        return ProductDraft::planStage($this, $context, $object, $args);
    }

    public function opStageProductPrices(Context $context, Transaction $tx, $object, array $args): array {
        return ProductDraft::stage($this, $context, $tx, $object, $args);
    }

    public function planApplyDraft(Context $context, $object, array $args) {
        return Drafts::planApply($this, $context, $object, $args);
    }

    public function opApplyDraft(Context $context, Transaction $tx, $object, array $args): array {
        return Drafts::apply($this, $context, $tx, $object, $args);
    }

    public function planDiscardDraft(Context $context, $object, array $args) {
        return Drafts::planDiscard($this, $context, $object, $args);
    }

    public function opDiscardDraft(Context $context, Transaction $tx, $object, array $args): array {
        return Drafts::discard($this, $context, $tx, $object, $args);
    }

    public function opListDrafts(Context $context, $object, array $args) {
        return array('drafts' => Drafts::items($this, $context));
    }

    public function opListGallery(Context $context, $object, array $args) {
        return MiniShop2Gallery::images($context, $object, $args);
    }

    public function planUploadGalleryImage(Context $context, $object, array $args) {
        return GalleryOperations::planUpload($context, $object, $args);
    }

    public function opUploadGalleryImage(Context $context, Transaction $tx, $object, array $args) {
        return GalleryOperations::upload($context, $tx, $object, $args);
    }

    public function planDeleteGalleryImage(Context $context, $object, array $args) {
        return GalleryOperations::planDelete($context, $object, $args);
    }

    public function opDeleteGalleryImage(Context $context, Transaction $tx, $object, array $args) {
        return GalleryOperations::delete($context, $tx, $object, $args);
    }

    /** The links of drafts follow the resources: after a call that may have added or removed a draft resource they are brought in line. */
    public function afterInvoke(Context $context, $op, array $result, array $info) {
        if (in_array($op, array('create_draft', 'apply_draft', 'discard_draft'), true)) { (new DraftStore($context->modx))->reconcile($context); }
    }

    /** modx_get and modx_list: a draft says which page it is a draft of, a page with a draft says which. */
    public function redact(Context $context, $object, array $fields, array $relations) {
        $flags = array();
        try {
            $id = (int) $object->get('id');
            $link = $this->listDraftLinks === null ? (new DraftStore($context->modx))->linkOf($id) : ($this->listDraftLinks[$id] ?? null);
            if ($link && $link['draft_id'] === (int) $object->get('id')) {
                $flags = array('draft_of' => $link['original_id']);
                if (ProductDraft::isLink($link)) {
                    $flags['product_draft'] = true;
                    if (MiniShop2::available($context)) { $flags['staged_prices'] = ProductDraft::stagedPrices($object) ?: new \stdClass(); }
                }
            } elseif ($link) {
                $flags = array('draft_id' => $link['draft_id']);
            }
        } catch (\Throwable $e) {
            // The markers are a convenience; a read never fails because of them.
        }
        return array($fields, $relations, $flags);
    }

    public function assertUpdatable(\modX $modx, $object, array $columns) {
        $link = (new DraftStore($modx))->ofDraft((int) $object->get('id'));
        if (!$link) { return; }
        if (ProductDraft::isLink($link)) {
            if ($columns) { ProductDraft::assertUpdate($modx, $object, $columns, $link); }
            return;
        }
        if (Drafts::isPublishedOrScheduled($columns + array(
            'published' => $object->get('published'),
            'pub_date' => $object->get('pub_date'),
            'unpub_date' => $object->get('unpub_date'),
        ))) {
            throw new ApiException('validation_failed', Drafts::PUBLICATION_ERROR);
        }
    }

    /** A page with an open draft, or a draft, is not deleted through the generic tools: the draft would be left behind or lost. */
    public function assertObjectWritable(\modX $modx, $object, $op) {
        if ($op !== 'delete') { return; }
        $id = (int) $object->get('id');
        $this->assertDeletableLink($id, (new DraftStore($modx))->linkOf($id));
    }

    private function assertDeletableLink($id, ?array $link) {
        if (!$link) { return; }
        if ($link['draft_id'] === $id) {
            throw new ApiException('validation_failed', "Resource {$id} is a draft of resource {$link['original_id']}. Use modx_invoke {kind: 'resource', op: 'discard_draft'} to throw it away or 'apply_draft' to put it on the page.");
        }
        throw new ApiException('validation_failed', "Resource {$id} has the open draft {$link['draft_id']}: discard or apply the draft first (modx_invoke {kind: 'resource', op: 'discard_draft' or 'apply_draft'}).");
    }

    /** Lock the descendants the native delete saves, then check draft links on pages going to the trash. */
    public function guardDeleteCascade(\modX $modx, Transaction $tx, $id): array {
        $ids = array((int) $id);
        $skipped = array_fill_keys(array((int) $modx->getOption('site_start'), (int) $modx->getOption('site_unavailable_page')), true);
        if (isset($skipped[(int) $id])) { throw new ApiException('validation_failed', "Resource {$id} is configured as the site start or unavailable page and cannot be deleted."); }
        $descendants = $this->descendants($modx, $id, $skipped);
        $affected = array();
        foreach ($descendants as $child) {
            $before = $tx->touch($this, $child);
            // MODX visits already trashed descendants too, but their draft links do not block the deletion.
            if ($before !== null) {
                $affected[] = $child;
                if (empty($before['fields']['deleted'])) { $ids[] = $child; }
            }
        }
        $store = new DraftStore($modx);
        foreach (array_chunk($ids, 200) as $page) {
            $links = $store->listLinks($page);
            foreach ($page as $resourceId) { $this->assertDeletableLink($resourceId, $links[$resourceId] ?? null); }
        }
        return $affected;
    }

    /** A draft never has children. */
    public function assertColumns(array $columns, $creating) {
        if (!isset($columns['parent']) || (int) $columns['parent'] < 1 || $this->context === null) { return; }
        if ($this->drafts()->isDraft((int) $columns['parent'])) {
            throw new ApiException('validation_failed', "Resource {$columns['parent']} is a draft and cannot be the parent of a page.");
        }
    }

    // ---- miniShop2: a product (class_key msProduct) keeps its price, options and extra categories outside the resource ----

    private $context;

    public function attach(Context $context) {
        $this->context = $context;
    }

    /** miniShop2 can be used on this site (installed, code present, group not switched off). */
    private function ms2Active() {
        return $this->context !== null && MiniShop2::siteAvailable($this->context);
    }

    public function prepare(\modX $modx) {
        if ($this->ms2Active()) { MiniShop2::load($modx); }
    }

    /**
     * A recorded state that holds product rows cannot be put back while miniShop2 is switched off or gone: the rows would
     * be left as they are and the undo would claim to have restored them.
     */
    public function managerLockOwner(\modX $modx, $key) {
        $resource = $this->findByKey($modx, $key);
        // getLock() reads the lock registry; a lock past its TTL reads as 0 (and MODX drops that message).
        return $resource ? (int) $resource->getLock() : 0;
    }

    public function releaseManagerLock(\modX $modx, $key, $userId) {
        $resource = $this->findByKey($modx, $key);
        if ($resource) { $resource->removeLock((int) $userId); }
    }

    public function openInManager(\modX $modx, $key) {
        $userId = $this->managerLockOwner($modx, $key);
        if (!$userId) { return null; }
        $user = $modx->getObject('modUser', $userId);
        return array('user_id' => $userId, 'username' => $user ? (string) $user->get('username') : '');
    }

    public function assertUndoable(\modX $modx, $key, $target) {
        if ($target !== null) {
            $link = (new DraftStore($modx))->ofDraft($key);
            if (ProductDraft::isLink($link)) { ProductDraft::assertShadow($modx, $link, $target['fields']); }
        }
        if ($target === null) {
            $removing = MiniShop2Gallery::productsInTree($modx, $key);
        } else {
            $removesProduct = ($target['fields']['class_key'] ?? '') !== 'msProduct'
                && MiniShop2Gallery::resourceClass($modx, $key) === 'msProduct';
            $removesData = isset($target['relations']['ms2_data']) && !$target['relations']['ms2_data'];
            $removing = $removesProduct || $removesData ? array($key) : array();
        }
        if ($removing) {
            if (!$this->ms2Active()) {
                throw new ApiException('not_reversible', 'Enable miniShop2 to verify the product data and gallery before this undo.');
            }
            MiniShop2Gallery::assertSafeRemoval($modx, $removing);
        }
        if ($target === null || $this->ms2Active()) { return; }
        foreach (array('ms2_data', 'ms2_options', 'ms2_categories') as $name) {
            if (!empty($target['relations'][$name])) {
                throw new ApiException('not_reversible', "Resource {$key} was recorded with its miniShop2 product data, which cannot be restored while miniShop2 is switched off or not installed. Switch it on (modxmcp.disabled_groups) and undo again.");
            }
        }
    }

    private static function isMs2Relation($name) {
        return in_array($name, array('ms2_data', 'ms2_options', 'ms2_categories'), true);
    }

    private static function ms2Specs() {
        return array(
            'ms2_data' => array(
                'class' => 'msProductData', 'fk' => 'id', 'present' => 'id', 'writable' => true, 'map' => true,
                'description' => 'miniShop2 product data (msProduct only) as {column: value}: article, price, old_price, weight, vendor (id of an ms2_vendor; the read result adds the read-only vendor_name), '
                    . 'made_in, new, popular, favorite, tags, color, size (lists of strings), source (media source id); image and thumb are read-only '
                    . '(the gallery maintains them). Writing changes only the given columns. A product has no options with the keys tags, color or size: '
                    . 'miniShop2 copies those columns into option values.',
            ),
            'ms2_options' => array(
                'class' => 'msProductOption', 'fk' => 'product_id', 'present' => 'key', 'writable' => true, 'map' => true,
                'description' => 'miniShop2 option values of a product (msProduct only) as {option key: [values]} (kind ms2_option declares the keys). '
                    . 'Writing replaces the values of each given key; [] removes the key; a key that is not a miniShop2 option is refused.',
            ),
            'ms2_categories' => array(
                'class' => 'msCategoryMember', 'fk' => 'product_id', 'present' => 'category_id', 'writable' => true,
                'description' => 'Ids of the additional miniShop2 categories of a product (msProduct only), not its parent. Writing replaces the set; every id must be an msCategory resource.',
            ),
        );
    }

    /** The relations that exist for this object: a resource of another class has no product data. */
    public function hasRelation(\modX $modx, $object, $name) {
        return !self::isMs2Relation($name) || (string) $object->get('class_key') === 'msProduct';
    }

    public function relationNotApplicable($object, $name) {
        if (!self::isMs2Relation($name)) { return parent::relationNotApplicable($object, $name); }
        return "Resource {$object->get('id')} is not a miniShop2 product (class_key msProduct); {$name} applies to products only.";
    }

    public function relationBlockReason(Context $context, $name) {
        return self::isMs2Relation($name) ? $context->capabilities->groupBlockReason(MiniShop2::GROUP, $context->token) : null;
    }

    /** msProduct::toArray() mixes in the product data, its option values and its vendor; those are relations here. */
    public function objectColumns($object) {
        if (method_exists($object, 'getResourceFieldsNames')) {
            $raw = property_exists($object, '_fields') ? $object->_fields : $object->toArray('', true);
            return array_intersect_key($raw, array_flip($object->getResourceFieldsNames()));
        }
        return parent::objectColumns($object);
    }

    /** A product must never be left without its data row (the shop breaks): the create processor makes it, this makes sure. */
    public function beforeCreate(Context $context, array $columns) {
        if (isset($columns['class_key']) && $columns['class_key'] === 'msProduct' && MiniShop2::siteAvailable($context)) {
            return function ($tx, $id) use ($context) { $this->ensureData($context->modx, (int) $id); };
        }
        return null;
    }

    private function ensureData(\modX $modx, $id) {
        MiniShop2::load($modx);
        if ($modx->getObject('msProductData', array('id' => $id), false)) { return $modx->getObject('msProductData', array('id' => $id), false); }
        $data = $modx->newObject('msProductData');
        $data->fromArray(array('id' => $id), '', true, true);
        if (!$data->save()) { throw new \RuntimeException("Cannot create the miniShop2 data of product {$id}."); }
        return $data;
    }

    /** One column of msProductData as the API shows it. */
    private static function dataValue($type, $raw) {
        if ($raw === null) { return $type === 'list' ? array() : ($type === 'string' ? '' : ($type === 'boolean' ? false : ($type === 'float' ? 0.0 : 0))); }
        switch ($type) {
            case 'float':   return (float) $raw;
            case 'integer': return (int) $raw;
            case 'boolean': return (bool) (int) $raw;
            case 'list':
                $list = is_string($raw) ? json_decode($raw, true) : $raw;
                return is_array($list) ? array_values($list) : array();
            default:        return (string) $raw;
        }
    }

    /** Values as miniShop2 keeps option values: trimmed, without duplicates and empty ones (msProductData::prepareOptionValues). */
    private static function cleanValues(array $values) {
        $out = array();
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value !== '' && !in_array($value, $out, true)) { $out[] = $value; }
        }
        return $out;
    }

    private function dataMap($modx, $id, $writableOnly) {
        $data = $modx->getObject('msProductData', array('id' => $id), false);
        $out = array();
        if (!$data) { return $out; }
        $row = $data->toArray('', true);
        foreach (MiniShop2::DATA_COLUMNS as $column => $definition) {
            if ($writableOnly && $definition[1]) { continue; }
            $out[$column] = self::dataValue($definition[0], array_key_exists($column, $row) ? $row[$column] : null);
        }
        return $out;
    }

    /** {option key: [values]} of a product without the keys miniShop2 mirrors from the JSON columns of its data. */
    private function optionMap($modx, $id) {
        $out = array();
        foreach ($modx->getCollection('msProductOption', array('product_id' => $id)) as $row) {
            $key = (string) $row->get('key');
            if (in_array($key, MiniShop2::MIRRORED_OPTIONS, true)) { continue; }
            $out[$key][] = (string) $row->get('value');
        }
        ksort($out, SORT_STRING);
        return $out;
    }

    public function relationSpecs() {
        $specs = $this->baseRelationSpecs();
        return $this->ms2Active() ? $specs + self::ms2Specs() : $specs;
    }

    private function baseRelationSpecs() {
        return array(
            'tvs' => array(
                'class' => 'modTemplateVarResource', 'fk' => 'contentid', 'present' => 'value', 'writable' => true, 'map' => true,
                'description' => 'Template variable values as {tv name: value}, for the TVs of the resource template. '
                    . 'Reads show the stored value, or the TV default when none is stored. Writing sets only the named TVs. '
                    . 'A TV of input type migx holds a JSON list of objects: it is read as that list when the stored text is valid JSON '
                    . '(otherwise as the text) and may be written as a list of objects (items without MIGX_id get one) or as a string.',
            ),
            'resource_groups' => array(
                'class' => 'modResourceGroupResource', 'fk' => 'document', 'present' => 'document_group',
                'description' => 'Ids of resource groups the resource belongs to.',
            ),
        );
    }

    /** editedon/editedby change on every save, and uri is derived unless frozen. */
    public function stateColumns(array $columns) {
        unset($columns['editedon'], $columns['editedby']);
        if (empty($columns['uri_override'])) { unset($columns['uri']); }
        return $columns;
    }

    /** By id, or by a name that is an alias, a URI or a title; ambiguous names are refused. */
    public function find(\modX $modx, array $ref) {
        if (isset($ref['id'])) { return parent::find($modx, $ref); }
        if (!isset($ref['name']) || $ref['name'] === '') { return null; }
        foreach (array('alias', 'uri', 'pagetitle') as $column) {
            $query = $modx->newQuery('modResource', array($column => (string) $ref['name']));
            $query->select(array('id'));
            $query->sortby('id', 'ASC');
            $query->limit(2);
            if (!$query->prepare() || !$query->stmt->execute()) { throw new \RuntimeException('Cannot look up the resource by name.'); }
            $id = $query->stmt->fetchColumn();
            if ($id === false) { continue; }
            $other = $query->stmt->fetchColumn();
            if ($other !== false) {
                throw new ApiException('validation_failed', "Several resources have {$column} '{$ref['name']}' (including ids {$id}, {$other}). Use the id.");
            }
            return parent::find($modx, array('id' => $id));
        }
        return null;
    }

    /** TVs attached to the resource template: name => [id, default, input type]. */
    public function templateTvs(\modX $modx, $object) {
        $out = array();
        foreach ($modx->getCollection('modTemplateVarTemplate', array('templateid' => (int) $object->get('template'))) as $link) {
            $tv = $modx->getObject('modTemplateVar', array('id' => $link->get('tmplvarid')), false);
            if ($tv) { $out[(string) $tv->get('name')] = array((int) $tv->get('id'), (string) $tv->get('default_text'), (string) $tv->get('type')); }
        }
        ksort($out, SORT_STRING);
        return $out;
    }

    public function presentRelation(\modX $modx, $object, $name) {
        if ($name === 'ms2_data') {
            $map = $this->dataMap($modx, (int) $object->get('id'), false);
            if (array_key_exists('vendor', $map)) {
                // Read side only: the name is not a column, the stored state and the revision do not carry it.
                $vendor = (int) $map['vendor'] > 0 ? $modx->getObject('msVendor', array('id' => (int) $map['vendor']), false) : null;
                $ordered = array();
                foreach ($map as $column => $value) {
                    $ordered[$column] = $value;
                    if ($column === 'vendor') { $ordered['vendor_name'] = $vendor ? (string) $vendor->get('name') : null; }
                }
                $map = $ordered;
            }
            return $map ? $map : new \stdClass();
        }
        if ($name === 'ms2_options') { $map = $this->optionMap($modx, (int) $object->get('id')); return $map ? $map : new \stdClass(); }
        if ($name === 'ms2_categories') {
            $ids = parent::presentRelation($modx, $object, $name);
            sort($ids, SORT_NUMERIC);
            return $ids;
        }
        if ($name !== 'tvs') { return parent::presentRelation($modx, $object, $name); }
        $stored = array();
        foreach ($modx->getCollection('modTemplateVarResource', array('contentid' => $object->get('id'))) as $row) {
            $stored[(int) $row->get('tmplvarid')] = (string) $row->get('value');
        }
        $out = array();
        foreach ($this->templateTvs($modx, $object) as $tvName => $tv) {
            $text = isset($stored[$tv[0]]) ? $stored[$tv[0]] : $tv[1];
            $out[$tvName] = $tv[2] === Migx::TV_TYPE ? self::migxValue($text) : $text;
        }
        return $out ? $out : new \stdClass();
    }

    public function storedRelation(\modX $modx, $object, $name) {
        if ($name === 'ms2_data') { $map = $this->dataMap($modx, (int) $object->get('id'), true); return $map ? $map : new \stdClass(); }
        if ($name !== 'tvs') { return parent::storedRelation($modx, $object, $name); }
        $names = array();
        foreach ($this->templateTvs($modx, $object) as $tvName => $tv) { $names[$tv[0]] = $tvName; }
        $out = array();
        foreach ($modx->getCollection('modTemplateVarResource', array('contentid' => $object->get('id'))) as $row) {
            $tvId = (int) $row->get('tmplvarid');
            if (isset($names[$tvId])) { $out[$names[$tvId]] = (string) $row->get('value'); }
        }
        ksort($out, SORT_STRING);
        return $out ? $out : new \stdClass();
    }

    public function writeRelation(\modX $modx, $object, $name, $value) {
        if (self::isMs2Relation($name)) { return $this->writeMs2($modx, $object, $name, $value); }
        if ($name !== 'tvs') { return parent::writeRelation($modx, $object, $name, $value); }
        $known = $this->templateTvs($modx, $object);
        foreach ($value as $tvName => $tvValue) {
            if (!isset($known[$tvName])) {
                throw new ApiException('validation_failed', "TV '{$tvName}' is not attached to template {$object->get('template')} of this resource. Its TVs: " . implode(', ', array_keys($known)) . '.');
            }
            if ($known[$tvName][2] === Migx::TV_TYPE && is_array($tvValue)) {
                $value[$tvName] = self::encodeMigxValue($tvName, $tvValue);
            } elseif (!is_scalar($tvValue)) {
                throw new ApiException('validation_failed', $known[$tvName][2] === Migx::TV_TYPE
                    ? "The value of TV '{$tvName}' must be a string or a list of objects."
                    : "The value of TV '{$tvName}' must be a string, number or boolean.");
            }
        }
        foreach ($value as $tvName => $tvValue) {
            if (!$object->setTVValue($known[$tvName][0], is_bool($tvValue) ? (int) $tvValue : (string) $tvValue)) {
                throw new \RuntimeException("Cannot save TV '{$tvName}'.");
            }
        }
    }

    // ---- MIGX: a TV of input type migx keeps a JSON list of objects ----

    /**
     * The stored text of a MIGX TV as the API shows it: the decoded list (or object) when the text is valid JSON,
     * otherwise the text itself (an empty value, a default such as "@CHUNK x", something an old version wrote).
     */
    private static function migxValue($text) {
        if (!is_string($text) || trim($text) === '') { return $text; }
        $decoded = json_decode($text, false);
        return json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || is_object($decoded)) ? $decoded : $text;
    }

    /**
     * The text MIGX stores for a list of objects: every item without MIGX_id gets one, continuing from the highest
     * present (as MIGX's own update processor does for a new row); the items keep their order.
     */
    private static function encodeMigxValue($tvName, array $items) {
        if ($items && array_keys($items) !== range(0, count($items) - 1)) {
            throw new ApiException('validation_failed', "The value of TV '{$tvName}' must be a list of objects (an object is not a list of rows).");
        }
        $highest = 0;
        foreach ($items as $index => $item) {
            if (!is_array($item) || ($item && array_keys($item) === range(0, count($item) - 1))) {
                throw new ApiException('validation_failed', "The value of TV '{$tvName}': item {$index} must be an object.");
            }
            if (isset($item['MIGX_id']) && $item['MIGX_id'] !== '' && is_numeric($item['MIGX_id']) && $item['MIGX_id'] > $highest) { $highest = $item['MIGX_id']; }
        }
        foreach ($items as $index => $item) {
            if (!isset($item['MIGX_id']) || $item['MIGX_id'] === '') { $items[$index]['MIGX_id'] = ++$highest; }
        }
        $text = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if ($text === false) { throw new ApiException('validation_failed', "The value of TV '{$tvName}' cannot be encoded as JSON (" . json_last_error_msg() . ').'); }
        return $text;
    }

    // ---- writing the product relations ----
    //
    // The rows are written directly (inside the transaction), the way msProductData::save() and the miniShop2 product
    // processors write them. The product update processor is not used for them: with `options` in its request, it
    // deletes every option value that is not assigned to one of the product's categories. miniShop2 fires no event of
    // its own around a product save; the core events OnBeforeDocFormSave / OnDocFormSave belong to the resource
    // processor, which runs when resource fields are written.

    private function writeMs2(\modX $modx, $object, $name, $value) {
        if (!$this->ms2Active()) { throw new ApiException('validation_failed', "Unknown relation '{$name}' for resource. See modx_describe."); }
        $id = (int) $object->get('id');
        if ((string) $object->get('class_key') !== 'msProduct') {
            throw new ApiException('validation_failed', "Resource {$id} is not a miniShop2 product (class_key msProduct); {$name} applies to products only.");
        }
        MiniShop2::load($modx);
        if ($name === 'ms2_data') { return $this->writeData($modx, $id, (array) $value); }
        if ($name === 'ms2_options') { return $this->writeOptions($modx, $id, (array) $value); }
        return $this->writeCategories($modx, $object, $id, (array) $value);
    }

    private function writeData(\modX $modx, $id, array $value) {
        $set = array();
        foreach ($value as $column => $given) {
            $column = (string) $column;
            if ($column === 'vendor_name') {
                throw new ApiException('validation_failed', "Column 'vendor_name' of ms2_data is read-only: it names the vendor; change the column 'vendor' (id of a vendor, kind ms2_vendor).");
            }
            if (!isset(MiniShop2::DATA_COLUMNS[$column])) {
                throw new ApiException('validation_failed', "Unknown column '{$column}' of ms2_data. Columns: " . implode(', ', array_keys(MiniShop2::DATA_COLUMNS)) . '.');
            }
            list($type, $readOnly) = MiniShop2::DATA_COLUMNS[$column];
            if ($readOnly) { throw new ApiException('validation_failed', "Column '{$column}' of ms2_data is read-only (the product gallery maintains it)."); }
            $set[$column] = $this->dataInput($modx, $column, $type, $given);
        }
        $data = $modx->getObject('msProductData', array('id' => $id), false);
        if (!$data) {
            $data = $modx->newObject('msProductData');
            $data->fromArray(array('id' => $id), '', true, true);
        }
        foreach ($set as $column => $given) { $data->set($column, $given); }
        if (!$data->save()) { throw new \RuntimeException("Cannot save the miniShop2 data of product {$id}."); }
    }

    private function dataInput(\modX $modx, $column, $type, $given) {
        $fail = function ($what) use ($column) { throw new ApiException('validation_failed', "Column '{$column}' of ms2_data must be {$what}."); };
        switch ($type) {
            case 'string':
                if (!is_string($given)) { $fail('a string'); }
                return $given;
            case 'float':
                if ((!is_int($given) && !is_float($given)) || !is_finite((float) $given) || $given < 0) { $fail('a number, zero or more'); }
                return $given;
            case 'integer':
                if (!is_int($given) || $given < 0) { $fail('a whole number, zero or more'); }
                if ($column === 'vendor' && $given > 0 && !$modx->getCount('msVendor', array('id' => $given))) {
                    throw new ApiException('validation_failed', "miniShop2 vendor {$given} does not exist.");
                }
                if ($column === 'source' && !$modx->getCount('sources.modMediaSource', array('id' => $given))) {
                    throw new ApiException('validation_failed', "Media source {$given} does not exist.");
                }
                return $given;
            case 'boolean':
                if (!is_bool($given)) { $fail('true or false'); }
                return $given ? 1 : 0;
            default:
                if (!is_array($given) || ($given && array_keys($given) !== range(0, count($given) - 1))) { $fail('a list of strings'); }
                foreach ($given as $item) { if (!is_string($item)) { $fail('a list of strings'); } }
                return self::cleanValues($given);
        }
    }

    private function writeOptions(\modX $modx, $id, array $value) {
        $plan = array();
        foreach ($value as $key => $values) {
            $key = (string) $key;
            if (in_array($key, MiniShop2::MIRRORED_OPTIONS, true)) {
                throw new ApiException('validation_failed', "'{$key}' is a column of ms2_data (miniShop2 copies it into option values); change it there.");
            }
            if (!$modx->getCount('msOption', array('key' => $key))) { throw new ApiException('validation_failed', "Unknown miniShop2 option '{$key}'."); }
            if (!is_array($values) || ($values && array_keys($values) !== range(0, count($values) - 1))) {
                throw new ApiException('validation_failed', "The value of option '{$key}' must be a list of values ([] removes the key).");
            }
            foreach ($values as $item) {
                if (!is_string($item) && !is_int($item) && !is_float($item)) { throw new ApiException('validation_failed', "The values of option '{$key}' must be strings or numbers."); }
            }
            $plan[$key] = self::cleanValues($values);
        }
        foreach ($plan as $key => $values) {
            $current = array();
            foreach ($modx->getCollection('msProductOption', array('product_id' => $id, 'key' => $key)) as $row) { $current[] = (string) $row->get('value'); }
            if ($current === $values) { continue; }
            $modx->removeCollection('msProductOption', array('product_id' => $id, 'key' => $key));
            foreach ($values as $item) {
                $row = $modx->newObject('msProductOption');
                $row->fromArray(array('product_id' => $id, 'key' => $key, 'value' => $item), '', true, true);
                if (!$row->save()) { throw new \RuntimeException("Cannot save option '{$key}' of product {$id}."); }
            }
        }
    }

    private function writeCategories(\modX $modx, $object, $id, array $value) {
        $parent = (int) $object->get('parent');
        $want = array();
        foreach ($value as $category) {
            if (!is_int($category) || $category < 1) { throw new ApiException('validation_failed', 'ms2_categories must be a list of resource ids.'); }
            if ($category === $parent) { throw new ApiException('validation_failed', "Resource {$category} is the parent category of the product; ms2_categories lists the additional categories only."); }
            if (!$modx->getCount('modResource', array('id' => $category, 'class_key' => 'msCategory'))) {
                throw new ApiException('validation_failed', "Resource {$category} is not a miniShop2 category (class_key msCategory).");
            }
            $want[$category] = true;
        }
        $have = array();
        foreach ($modx->getCollection('msCategoryMember', array('product_id' => $id)) as $row) { $have[(int) $row->get('category_id')] = true; }
        foreach (array_keys(array_diff_key($have, $want)) as $category) {
            $modx->removeCollection('msCategoryMember', array('product_id' => $id, 'category_id' => $category));
        }
        foreach (array_keys(array_diff_key($want, $have)) as $category) {
            $row = $modx->newObject('msCategoryMember');
            $row->fromArray(array('product_id' => $id, 'category_id' => $category), '', true, true);
            if (!$row->save()) { throw new \RuntimeException("Cannot add product {$id} to category {$category}."); }
        }
    }

    /**
     * msProductData::save() creates a new row with the default media source whatever the row said, so a restored
     * row gets its source put back.
     */
    public function restoreRelation(\modX $modx, $name, array $spec, $key, array $rows) {
        if ($name !== 'ms2_data') { return false; }
        $data = $modx->getObject('msProductData', array('id' => $key), false);
        if (!$rows) {
            if ($data) {
                MiniShop2Gallery::assertSafeRemoval($modx, array($key));
                if (!$data->remove()) { throw new \RuntimeException("Cannot remove the miniShop2 data of product {$key}."); }
            }
            return true;
        }

        $row = reset($rows);
        if ($data) {
            // The gallery owns the current cover URLs. Removing the data row would also remove the files and product links.
            unset($row['image'], $row['thumb']);
        } else {
            $data = $modx->newObject('msProductData');
        }
        $data->fromArray($row, '', true, true);
        if (!$data->save()) { throw new \RuntimeException("Cannot restore the miniShop2 data of product {$key}."); }
        if (isset($row['source']) && (string) $data->get('source') !== (string) $row['source']) {
            $data->set('source', $row['source']);
            if (!$data->save()) { throw new \RuntimeException("Cannot restore the miniShop2 data of product {$key}."); }
        }
        return true;
    }

    /** Descendants breadth first, skipping any excluded branch roots and their descendants. */
    public function descendants(\modX $modx, $id, array $skipped = array(), bool $deletedOnly = false) {
        $all = array();
        $level = array((int) $id);
        while ($level) {
            $next = array();
            foreach ($level as $parent) {
                $where = array('parent' => $parent) + ($deletedOnly ? array('deleted' => true) : array());
                foreach ($modx->getCollection('modResource', $where) as $child) {
                    $childId = (int) $child->get('id');
                    if (!isset($skipped[$childId])) { $next[] = $childId; }
                }
            }
            $all = array_merge($all, $next);
            if (count($all) > self::CASCADE_LIMIT) {
                throw new ApiException('validation_failed', "Resource {$id} has more than " . self::CASCADE_LIMIT . ' descendants; change it in parts.');
            }
            $level = $next;
        }
        return $all;
    }

    public function alsoAffected(\modX $modx, $id, array $columns, $op) {
        $affected = array();
        if ($op === 'delete' || $op === 'undelete') { return $this->descendants($modx, $id, array(), $op === 'undelete'); }
        // MODX maintains isfolder of the old and new parent.
        if (isset($columns['parent']) && (int) $columns['parent'] > 0) { $affected[] = (int) $columns['parent']; }
        if ($id !== null) {
            $current = parent::find($modx, array('id' => $id));
            if ($current && isset($columns['parent']) && (int) $current->get('parent') > 0) { $affected[] = (int) $current->get('parent'); }
            // Children follow their parent into another context.
            if ($current && isset($columns['context_key']) && (string) $columns['context_key'] !== (string) $current->get('context_key')) {
                $affected = array_merge($affected, $this->descendants($modx, $id));
            }
        }
        return array_values(array_unique($affected));
    }

    public function writeWarnings($object) {
        $class = (string) $object->get('class_key');
        // With miniShop2 usable, a product's data is part of its state and is journaled.
        if ($class === 'msProduct' && $this->ms2Active()) { return array(); }
        if (in_array($class, array('', 'modDocument', 'modResource', 'modWebLink', 'modSymLink', 'modStaticResource'), true)) { return array(); }
        return array("Resource {$object->get('id')} has class {$class}: data that class keeps outside the resource table is not journaled and is not restored by modx_undo.");
    }
}
