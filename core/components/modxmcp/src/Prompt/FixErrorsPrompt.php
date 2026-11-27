<?php
namespace ModxMCP\Prompt;

final class FixErrorsPrompt extends Prompt {
    public function name() { return 'fix_errors'; }
    public function title() { return $this->russian ? 'Разобрать ошибки сайта' : 'Investigate site errors'; }
    public function description() {
        return $this->russian ? 'Разобрать журнал ошибок, найти причины и предложить исправления.'
            : 'Inspect the error log, find causes and propose fixes.';
    }
    public function requiredTools() { return array('modx_read_log'); }

    public function arguments() {
        return array(self::argument('since', $this->russian ? 'За какой период, например «сегодня»' : 'Time period, such as today', false));
    }

    protected function text(array $args) {
        if (!$this->russian) {
            return "Investigate the site's errors.\n\n"
                . "1. Read recent errors using `modx_read_log`.\n"
                . "2. Group them by message and location.\n"
                . "3. Find the originating element or file using `modx_search`, `modx_find_usages` and `modx_view_code`.\n"
                . "4. Explain each cause and propose a fix.\n"
                . "5. Apply approved fixes in separate changesets.\n"
                . "6. Read `modx_read_log` again and report which errors remain.";
        }
        return "Разбери ошибки сайта.\n\n"
            . "1. `modx_read_log`: свежие ошибки.\n"
            . "2. Сгруппируй их по сообщению и месту.\n"
            . "3. Для каждой группы найди элемент или файл-причину: `modx_search`, `modx_find_usages`, `modx_view_code`.\n"
            . "4. Объясни причину и предложи исправление.\n"
            . "5. Меняй только после подтверждения человека; каждое исправление отдельным changeset.\n"
            . "6. После исправлений снова прочитай журнал (`modx_read_log`) и сообщи, что осталось.";
    }
}
