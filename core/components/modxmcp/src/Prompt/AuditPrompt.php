<?php
namespace ModxMCP\Prompt;

final class AuditPrompt extends Prompt {
    public function name() { return 'audit'; }
    public function title() { return $this->russian ? 'Провести аудит' : 'Audit the site'; }
    public function description() {
        return $this->russian ? 'Найти проблемы сайта и предложить исправления. Вносить только согласованные изменения.'
            : 'Find site issues, propose fixes and apply the changes the user approves.';
    }

    public function arguments() {
        return array(self::argument('focus', $this->russian ? 'На чём сосредоточиться, например «только битые ссылки»' : 'Audit focus, such as broken links only', false));
    }

    protected function text(array $args) {
        if (!$this->russian) {
            return "Audit the site.\n\n"
                . "1. Call `modx_audit_site`.\n"
                . "2. Group findings by severity and affected object.\n"
                . "3. Explain each cause in one line. Use `modx_find_usages` and `modx_view_code` as needed.\n"
                . "4. List proposed fixes. For chunk, snippet and TV names, `modx_invoke {kind, id, op: \"rename\", args: {new_name}}` previews references. Apply with `confirm: true` and `expected_revisions`. Check the `manual` entries separately.\n"
                . "5. Wait for approval of specific fixes. Say if the token needs a scope above read to proceed.\n"
                . "6. For each approved fix, create a `modx_checkpoint`, apply the change and run `modx_check_page` on affected pages.";
        }
        return "Проведи аудит сайта.\n\n"
            . "1. Вызови `modx_audit_site`.\n"
            . "2. Сгруппируй находки по важности и по объектам.\n"
            . "3. Для каждой ошибки объясни причину одной строкой; где нужно, используй `modx_find_usages` и `modx_view_code`.\n"
            . "4. Предложи исправления нумерованным списком. Для старых или неудачных имён чанков, сниппетов и TV предложи переименование: `modx_invoke {kind, id, op: \"rename\", args: {new_name}}` показывает план со всеми ссылками, подтверждается через `confirm: true` и `expected_revisions`; то, что попало в список `manual`, проверь руками.\n"
            . "5. Ничего не меняй, пока человек не выберет пункты. Для исправлений нужен токен с областью выше read; если её нет, скажи об этом.\n"
            . "6. Для каждого выбранного пункта: `modx_checkpoint`, исправление, затем `modx_check_page` затронутых страниц.";
    }
}
