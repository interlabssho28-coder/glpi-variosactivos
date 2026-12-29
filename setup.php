<?php
/**
 * Plugin variosactivos para GLPI 11.0.x
 * - Añade el tipo de pregunta "Varios activos" (selección múltiple) a los formularios nativos.
 * - Soporta filtrado opcional por subtipo de activo (p. ej. Laptop, Escritorio, Servidor).
 * - Vincula automáticamente todos los activos seleccionados al Cambio, Ticket o Problema creado.
 */
declare(strict_types=1);

use Glpi\Form\Destination\AnswersSet_FormDestinationItem;
use Glpi\Form\QuestionType\QuestionTypesManager;
use Glpi\Plugin\Hooks;
use GlpiPlugin\Variosactivos\QuestionTypeVariosActivos;

define('PLUGIN_VARIOSACTIVOS_VERSION', '1.1.0');

function plugin_version_variosactivos(): array
{
    return [
        'name'         => 'Varios activos en formularios',
        'version'      => PLUGIN_VARIOSACTIVOS_VERSION,
        'author'       => 'Luís Berrio',
        'license'      => 'GPLv2+',
        'homepage'     => 'https://github.com/interlabssho28-coder/glpi-variosactivos',
        'requirements' => [
            'glpi' => [
                'min' => '11.0.0',
                'max' => '12.1.0',
            ],
            'php'  => [
                'min' => '8.2',
            ],
        ],
    ];
}

function plugin_init_variosactivos(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS[Hooks::CSRF_COMPLIANT]['variosactivos'] = true;

    if (!Plugin::isPluginActive('variosactivos')) {
        return;
    }

    // Nuevo tipo de pregunta en la categoría "Elemento" del editor de formularios
    QuestionTypesManager::getInstance()->registerPluginQuestionType(new QuestionTypeVariosActivos());

    // Se dispara cuando el formulario crea el Cambio/Ticket/Problema y lo enlaza a las respuestas
    $PLUGIN_HOOKS[Hooks::ITEM_ADD]['variosactivos'] = [
        AnswersSet_FormDestinationItem::class => 'plugin_variosactivos_destination_add',
    ];
}

function plugin_variosactivos_check_prerequisites(): bool
{
    return true;
}

function plugin_variosactivos_check_config(bool $verbose = false): bool
{
    return true;
}
