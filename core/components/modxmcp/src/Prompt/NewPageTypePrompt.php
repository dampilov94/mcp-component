<?php
namespace ModxMCP\Prompt;

use ModxMCP\Auth\Scope;

final class NewPageTypePrompt extends Prompt {
    public function name() { return 'new_page_type'; }
    public function title() { return $this->russian ? 'Новый тип страницы' : 'Create a page type'; }
    public function description() {
        return $this->russian ? 'Спроектировать и создать шаблон, TV и чанки для нового типа страниц.'
            : 'Design and create a template, TVs and chunks for a new page type.';
    }
    public function requiredScope() { return Scope::DEVELOP; }

    public function arguments() {
        return array(self::argument('description', $this->russian ? 'Какой тип страницы нужен' : 'Requested page type', true));
    }

    protected function text(array $args) {
        if (!$this->russian) {
            return "Create a new page type.\n\n"
                . "1. Plan its template, TVs and chunks. Check TV types with `modx_invoke {kind: \"tv\", op: \"suggest_type\"}` and `list_input_types`. Consult `modx_help {topic: \"tv_input_types\"}` and existing templates.\n"
                . "2. List what will be created and get approval before creating anything.\n"
                . "3. Create a `modx_checkpoint`.\n"
                . "4. Use `modx_create` and start with `dry_run` where available. Attach the TVs to the template.\n"
                . "5. Create a test page with `published: false`. Run `modx_check_page {id}` and address status errors, unresolved tags and log errors. Ask the user to open its preview in the MODX manager.\n"
                . "6. Report what was created and how to revert it with `modx_undo {to_checkpoint}`.";
        }
        return "Создай новый тип страницы.\n\n"
            . "1. Сначала план: шаблон, TV с типами полей (`modx_invoke {kind: \"tv\", op: \"suggest_type\"}` и `list_input_types`), чанки. Сверься с `modx_help {topic: \"tv_input_types\"}` и с уже существующими шаблонами.\n"
            . "2. Покажи список того, что будет создано, и спроси согласия. Без него ничего не создавай.\n"
            . "3. `modx_checkpoint`.\n"
            . "4. Создавай через `modx_create`; где доступно, сначала с `dry_run`. Прикрепи TV к шаблону.\n"
            . "5. Создай тестовую страницу с `published: false`, проверь её `modx_check_page {id}` (статус, нераспарсенные теги, ошибки в логе), исправь найденное и затем попроси человека открыть её предпросмотр из менеджера MODX.\n"
            . "6. Сообщи, что создано, и как всё отменить: `modx_undo {to_checkpoint}`.";
    }
}
