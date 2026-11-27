<?php
namespace ModxMCP\Prompt;

use ModxMCP\Auth\Scope;

final class ChangePagePrompt extends Prompt {
    public function name() { return 'change_page'; }
    public function title() { return $this->russian ? 'Изменить страницу через черновик' : 'Edit a page through a draft'; }
    public function description() {
        return $this->russian ? 'Изменить страницу в черновике, показать предпросмотр и применить после согласия человека.'
            : 'Edit a draft, share a preview and apply it after approval.';
    }
    public function requiredScope() { return Scope::CONTENT; }
    public function requiredTools() { return array('modx_invoke'); }

    public function arguments() {
        return array(
            self::argument('page', $this->russian ? 'Страница: id или заголовок' : 'Page ID or title', true),
            self::argument('change', $this->russian ? 'Что изменить' : 'Requested change', true),
        );
    }

    protected function text(array $args) {
        if (!$this->russian) {
            return "Edit the page through a draft. Keep the live page as it is until the user approves.\n\n"
                . "1. Find the page with `modx_list {kind: \"resource\", query}` or `modx_get`. If several pages match, ask which one to use.\n"
                . "2. Create a draft with `modx_invoke {kind: \"resource\", id, op: \"create_draft\"}`.\n"
                . "3. Edit only the `draft_id`. Use `modx_edit_code` for code and text and `modx_update` for fields and TVs.\n"
                . "4. Run `modx_check_page {id: draft_id}` and address status errors, unresolved tags and new log entries. Share the manager preview link (`preview_url`, which requires a manager session) and the `apply_draft` plan without `confirm`.\n"
                . "5. Run `apply_draft` with `confirm: true` only after explicit approval.\n"
                . "6. If the original has changed (`original_changed` or `revision_conflict`), show the differences and ask how to proceed.";
        }
        return "Измени страницу через черновик: живая страница остаётся прежней, пока человек не согласится.\n\n"
            . "1. Найди страницу (`modx_list {kind: \"resource\", query}` или `modx_get`). Если подходит несколько, спроси, какая нужна.\n"
            . "2. Создай черновик: `modx_invoke {kind: \"resource\", id, op: \"create_draft\"}`.\n"
            . "3. Вноси изменения только в черновик (`draft_id`): код и текст через `modx_edit_code`, поля и TV через `modx_update`.\n"
            . "4. Проверь черновик: `modx_check_page {id: draft_id}` (статус, нераспарсенные теги, ошибки в логе) и исправь найденное. Затем дай человеку ссылку на предпросмотр из менеджера (`preview_url`; её видит только человек, вошедший в менеджер) и краткий план изменений: `op: \"apply_draft\"` без `confirm`.\n"
            . "5. Применяй (`apply_draft` с `confirm: true`) только после слов человека, что можно.\n"
            . "6. Если страница изменилась за это время (`original_changed` или `revision_conflict`), покажи разницу и спроси, что делать.";
    }
}
