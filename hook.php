<?php
/**
 * Hooks del plugin variosactivos (GLPI 11.0.x)
 */
declare(strict_types=1);

use Glpi\Form\AnswersSet;
use Glpi\Form\Destination\AnswersSet_FormDestinationItem;
use GlpiPlugin\Variosactivos\QuestionTypeVariosActivos;

function plugin_variosactivos_install(): bool
{
    return true;
}

function plugin_variosactivos_uninstall(): bool
{
    return true;
}

/**
 * Vincula al objeto ITIL creado (Cambio, Ticket o Problema) todos los activos
 * elegidos en preguntas de tipo "Varios activos".
 */
function plugin_variosactivos_destination_add(AnswersSet_FormDestinationItem $link): void
{
    $itil_type = (string) ($link->fields['itemtype'] ?? '');
    $itil_id   = (int) ($link->fields['items_id'] ?? 0);
    if (!is_a($itil_type, CommonITILObject::class, true) || $itil_id <= 0) {
        return;
    }

    $answers_set = new AnswersSet();
    if (!$answers_set->getFromDB((int) ($link->fields['forms_answerssets_id'] ?? 0))) {
        return;
    }

    $question_type     = new QuestionTypeVariosActivos();
    $allowed_itemtypes = $question_type->getAllowedItemtypes();
    $link_class        = $itil_type::getItemLinkClass();
    $fk                = $itil_type::getForeignKeyField();

    foreach ($answers_set->getAnswersByType(QuestionTypeVariosActivos::class) as $answer) {
        $values = $answer->getRawAnswer();
        if (!is_array($values)) {
            continue;
        }
        foreach ($values as $value) {
            if (
                !is_array($value)
                || !isset($value['itemtype'], $value['items_id'])
                || !in_array($value['itemtype'], $allowed_itemtypes, true)
                || !is_a($value['itemtype'], CommonDBTM::class, true)
                || (int) $value['items_id'] <= 0
            ) {
                continue;
            }
            // El núcleo ignora duplicados automáticamente (prepareInputForAdd devuelve false)
            Session::callAsSystem(static fn() => (new $link_class())->add([
                $fk        => $itil_id,
                'itemtype' => $value['itemtype'],
                'items_id' => (int) $value['items_id'],
            ]));
        }
    }
}
