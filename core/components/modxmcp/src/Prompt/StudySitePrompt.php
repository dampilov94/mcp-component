<?php
namespace ModxMCP\Prompt;

final class StudySitePrompt extends Prompt {
    public function name() { return 'study_site'; }
    public function title() { return $this->russian ? 'Изучить сайт' : 'Study the site'; }
    public function description() {
        return $this->russian ? 'Составить краткую карту сайта, ничего не меняя.' : 'Map the site without making changes.';
    }

    protected function text(array $args) {
        if (!$this->russian) {
            return "Study the site before making any changes.\n\n"
                . "1. `modx_site_info` for versions, counts, contexts and installed extras.\n"
                . "2. `modx_capabilities` for the tools available to this token and reasons for exclusions.\n"
                . "3. `modx_help {topic: \"getting_started\"}` for the working guide.\n"
                . "4. `modx_resource_tree` for the top levels of the page tree.\n"
                . "5. `modx_list {kind: \"template\"}` and `modx_list {kind: \"tv\"}` for templates and their TVs.\n"
                . "6. `modx_dependency_graph {format: \"summary\"}` for element relationships.\n"
                . "7. `modx_audit_site` for a summary only.\n\n"
                . "Return a brief map of the contexts, page types, key chunks and snippets, installed extras and issues found.";
        }
        return "Изучи сайт перед работой. Ничего не меняй.\n\n"
            . "1. `modx_site_info`: версии, счётчики, контексты, установленные дополнения.\n"
            . "2. `modx_capabilities`: что доступно этому токену и почему что-то недоступно.\n"
            . "3. `modx_help {topic: \"getting_started\"}`: рабочее руководство.\n"
            . "4. `modx_resource_tree`: верхние уровни дерева страниц.\n"
            . "5. Шаблоны и их TV: `modx_list {kind: \"template\"}` и `modx_list {kind: \"tv\"}`.\n"
            . "6. `modx_dependency_graph {format: \"summary\"}`: как связаны элементы.\n"
            . "7. `modx_audit_site`: только сводка.\n\n"
            . "Ответь короткой картой сайта: контексты, типы страниц, ключевые чанки и сниппеты, дополнения, найденные проблемы.";
    }
}
