<?php
namespace ModxMCP\Kind;

use ModxMCP\Context;

use ModxMCP\ApiException;
use ModxMCP\Auth\Scope;

/**
 * Manager and web users. Contact data and the block state live in the user's profile row
 * (`via` fields); the password is write-only; users with the sudo flag, and the service user
 * the API itself runs as, are protected.
 */
final class UserKind extends Kind {
    const SERVICE_MESSAGE = 'The service user of modxMCP cannot be changed through the API.';
    const SUDO_MESSAGE = 'A user with the sudo flag cannot be deleted or copied, and its username, password, active or block settings cannot be changed through the API.';
    private const BLOCK_DATES = array('blockeduntil', 'blockedafter');
    private const AUTH_COLUMNS = array('password', 'cachepwd', 'salt', 'hash_class', 'remote_key', 'remote_data');

    public function managerEvents() {
        return array(
            'OnBeforeUserFormSave' => array('role' => 'before_save', 'param' => 'user'),
            'OnUserFormSave' => array('role' => 'save', 'param' => 'user'),
            'OnBeforeUserFormDelete' => array('role' => 'before_delete', 'param' => 'user'),
            'OnUserFormDelete' => array('role' => 'delete', 'param' => 'user'),
            'OnUserActivate' => array('role' => 'touch', 'param' => 'user'),
            'OnUserDeactivate' => array('role' => 'touch', 'param' => 'user'),
        );
    }

    public function name() { return 'user'; }
    public function label() { return 'User'; }
    public function modelClass() { return 'modUser'; }
    public function processorPath() { return 'security/user/'; }
    public function deleteProcessor() { return 'delete'; }
    public function processorExtras($op) { return array(); }
    public function group() { return 'access'; }
    // Users carry personal data: even reading them needs the admin scope.
    public function readScope() { return Scope::ADMIN; }
    public function writeScope() { return Scope::ADMIN; }
    public function nameField() { return 'username'; }

    public function fields() {
        $profile = function ($type, array $more = array()) { return array('type' => $type, 'via' => 'profile') + $more; };
        return array(
            'id'            => array('type' => 'integer', 'list' => true, 'read_only' => true),
            'username'      => array('type' => 'string', 'list' => true, 'required' => true),
            'active'        => array('type' => 'boolean', 'list' => true, 'description' => 'A new user is inactive unless this is true.'),
            'sudo'          => array('type' => 'boolean', 'list' => true, 'read_only' => true, 'description' => 'Super user; never changed through the API.'),
            'primary_group' => array('type' => 'integer', 'list' => true, 'description' => 'Id of the primary user group, 0 for none.'),
            'class_key'     => array('type' => 'string', 'read_only' => true),
            'fullname'      => $profile('string', array('list' => true)),
            'email'         => $profile('string', array('list' => true)),
            'phone'         => $profile('string'),
            'mobilephone'   => $profile('string'),
            'comment'       => $profile('string'),
            'blocked'       => $profile('boolean', array('list' => true)),
            'blockeduntil'  => $profile('string', array('format' => 'datetime', 'description' => 'Blocked until this time; "" for none.')),
            'blockedafter'  => $profile('string', array('format' => 'datetime', 'description' => 'Blocked after this time; "" for none.')),
            'lastlogin'     => $profile('string', array('format' => 'datetime', 'read_only' => true, 'derived' => true)),
            'thislogin'     => $profile('string', array('format' => 'datetime', 'read_only' => true, 'derived' => true)),
            'logincount'    => $profile('integer', array('read_only' => true, 'derived' => true)),
            'password'      => array('type' => 'string', 'write_only' => true, 'required' => true,
                'description' => 'Write-only: required on create, optional on update, never returned. MODX enforces password_min_length.'),
        );
    }

    public function relationSpecs() {
        return array(
            // Every login rewrites these; they must not look like a change made behind the journal's back.
            'profile' => array('class' => 'modUserProfile', 'fk' => 'internalKey', 'present' => 'id', 'hidden' => true,
                'ignore_columns' => array('sessionid', 'lastlogin', 'thislogin', 'logincount', 'failedlogincount'),
                'description' => 'The profile row; its fields are the `via` fields of the user.'),
            'groups' => array('class' => 'modUserGroupMember', 'fk' => 'member', 'present' => array('user_group', 'role'),
                'description' => 'Groups of the user with their role ids. Changed with modx_invoke add_member / remove_member on user_group.'),
            'settings' => array('class' => 'modUserSetting', 'fk' => 'user', 'delete_only' => true),
        );
    }

    /** session_stale is set by MODX whenever permissions are flushed. */
    public function stateColumns(array $columns) {
        unset($columns['session_stale']);
        return $columns;
    }

    private $listProfiles = null;

    public function prepareList(Context $context, array $objects, array $fields) {
        $definitions = $this->fields();
        foreach ($fields as $field) {
            if (($definitions[$field]['via'] ?? null) !== 'profile') { continue; }
            $ids = array_map(array($this, 'keyOf'), $objects);
            $this->listProfiles = array();
            if ($ids) {
                foreach ($context->modx->getCollection('modUserProfile', array('internalKey:IN' => $ids)) as $profile) {
                    $this->listProfiles[(int) $profile->get('internalKey')] = $profile;
                }
            }
            break;
        }
    }

    public function finishList() { $this->listProfiles = null; }

    public function viaRow($object, $relation) {
        if ($relation !== 'profile') { return null; }
        return $this->listProfiles === null ? $object->getOne('Profile') : ($this->listProfiles[(int) $object->get('id')] ?? null);
    }

    // ---- what the processors need ----

    /**
     * The password goes through the processors' own mechanism: a specified password, never one
     * generated or e-mailed by MODX. Everything else passes unchanged; the update data already
     * carries the current active, blocked and sudo values (Objects::save sends the whole record),
     * which the update processor needs: it resets an absent checkbox, sudo included, to off.
     */
    public function processorData($op, array $data) {
        if ($op === 'update' && !empty($data['sudo'])) {
            // Preserve the stored timestamps without asking MODX to parse the date strings again.
            foreach (self::BLOCK_DATES as $column) { unset($data[$column]); }
        }
        if (!array_key_exists('password', $data)) { return $data; }
        $password = $data['password'];
        unset($data['password']);
        $data['passwordgenmethod'] = 'spec';
        $data['specifiedpassword'] = $password;
        $data['confirmpassword'] = $password;
        $data['passwordnotifymethod'] = 's';
        if ($op === 'update') { $data['newpassword'] = 'true'; }
        return $data;
    }

    /** A copy has no memberships, so it has no primary group either. */
    public function duplicateOverrides($source) {
        return array('primary_group' => 0) + parent::duplicateOverrides($source);
    }

    // ---- protection ----

    private function isService(\modX $modx, $id) {
        return (int) $id === (int) $modx->getOption('modxmcp.service_user_id', null, 1);
    }

    public function assertObjectWritable(\modX $modx, $object, $op) {
        if ($this->isService($modx, $object->get('id'))) { throw new ApiException('validation_failed', self::SERVICE_MESSAGE); }
        if (($op === 'delete' || $op === 'duplicate') && $object->get('sudo')) {
            throw new ApiException('validation_failed', self::SUDO_MESSAGE);
        }
    }

    public function assertUpdatable(\modX $modx, $object, array $columns) {
        if (!$object->get('sudo')) { return; }
        // The same value is no change; anything else about a sudo user's login is refused.
        $refused = array_key_exists('password', $columns);
        foreach (array('username', 'active', 'blocked') as $column) {
            if (!array_key_exists($column, $columns)) { continue; }
            $current = $this->rawValue($object, $column);
            if ($column === 'username' ? (string) $current !== (string) $columns[$column] : (bool) $current !== (bool) $columns[$column]) { $refused = true; }
        }
        foreach (self::BLOCK_DATES as $column) {
            if (!array_key_exists($column, $columns)) { continue; }
            $current = $this->rawValue($object, $column);
            $date = $columns[$column];
            if (self::datetime($current) === $date) { continue; }
            $timestamp = $date === '' ? 0 : strtotime(str_replace('-', '/', $date));
            if ($timestamp !== (int) $current) { $refused = true; }
        }
        if ($refused) { throw new ApiException('validation_failed', self::SUDO_MESSAGE); }
    }

    /** User-requested history operations use this guard. Transaction rollback restores its capture directly. */
    public function assertExplicitUndo(\modX $modx, $id, ?array $current, ?array $target) {
        if ($this->isService($modx, $id)) { throw new ApiException('not_reversible', self::SERVICE_MESSAGE); }
        if (empty($current['fields']['sudo']) && empty($target['fields']['sudo'])) { return; }
        if ($current === null || $target === null || self::protectedState($current) !== self::protectedState($target)) {
            throw new ApiException('not_reversible', 'Undo cannot create or remove a sudo user or change its login or block settings.');
        }
    }

    private static function protectedState(array $state): array {
        $fields = $state['fields'];
        $profile = $state['relations']['profile'][0] ?? null;
        return array(
            'sudo' => !empty($fields['sudo']), 'active' => !empty($fields['active']),
            'profile_present' => $profile !== null,
            'blocked' => !empty($profile['blocked']),
            'blockeduntil' => (int) ($profile['blockeduntil'] ?? 0), 'blockedafter' => (int) ($profile['blockedafter'] ?? 0),
        ) + array_intersect_key($fields, array_flip(array_merge(array('username', 'class_key'), self::AUTH_COLUMNS)));
    }

    // ---- what a diff and the journal may show ----

    /** The stored hash and everything that goes with it; the generic column-name pattern would miss cachepwd and hash_class. */
    public function secretColumns(array $state) {
        return array_merge(self::AUTH_COLUMNS, array('session_stale'));
    }

    public function maskRelationRows($name, array $rows) {
        if ($name !== 'profile') { return $rows; }
        foreach ($rows as $index => $row) { unset($rows[$index]['sessionid']); }
        return $rows;
    }
}
