<?php

declare(strict_types=1);

namespace GlpiPlugin\Variosactivos;

use CommonDBTM;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\JsonFieldInterface;
use Glpi\Form\Condition\ConditionHandler\EmptyConditionHandler;
use Glpi\Form\Condition\ConditionHandler\VisibilityConditionHandler;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\AbstractQuestionType;
use Glpi\Form\QuestionType\QuestionTypeCategory;
use Glpi\Form\QuestionType\QuestionTypeCategoryInterface;
use Line;
use Override;
use PassiveDCEquipment;
use PDU;
use Rack;
use Software;

/**
 * Pregunta de formulario que permite elegir varios activos del mismo tipo.
 * Respuesta guardada: lista de ['itemtype' => ..., 'items_id' => ...].
 * Opcional: filtrar la lista por subtipo del activo (ComputerType, PrinterType...)
 * mediante extra_data types_ids / types_exclude.
 */
final class QuestionTypeVariosActivos extends AbstractQuestionType
{
    private const DEFAULT_ITEMTYPE = 'Computer';

    /** @return string[] */
    public function getAllowedItemtypes(): array
    {
        global $CFG_GLPI;

        return array_values(array_unique(array_merge(
            $CFG_GLPI['asset_types'] ?? [],
            [Software::class, Line::class, PassiveDCEquipment::class, PDU::class, Rack::class]
        )));
    }

    public function getItemtype(?Question $question): string
    {
        $itemtype = null;
        if ($question !== null) {
            $config = $question->getExtraDataConfig();
            if ($config instanceof VariosActivosConfig) {
                $itemtype = $config->getItemtype();
            }
        }

        return in_array($itemtype, $this->getAllowedItemtypes(), true) ? $itemtype : self::DEFAULT_ITEMTYPE;
    }

    public function getConfig(?Question $question): VariosActivosConfig
    {
        $data = json_decode((string) ($question?->fields['extra_data'] ?? ''), true);
        return VariosActivosConfig::jsonDeserialize(is_array($data) ? $data : []);
    }

    /** Clase del desplegable de subtipo del activo (ComputerType...) o null si no aplica */
    public static function getTypeClass(string $itemtype): ?string
    {
        $type_class = $itemtype . 'Type';
        if (!is_a($type_class, CommonDBTM::class, true)) {
            return null;
        }
        $item = getItemForItemtype($itemtype);
        return ($item && $item->isField($type_class::getForeignKeyField())) ? $type_class : null;
    }

    /** Condición SQL del filtro por subtipo, o [] si la pregunta no filtra */
    public function getTypeCondition(?Question $question): array
    {
        $config     = $this->getConfig($question);
        $itemtype   = $this->getItemtype($question);
        $type_class = self::getTypeClass($itemtype);
        if ($type_class === null || $config->getTypesIds() === []) {
            return [];
        }
        $field = $itemtype::getTable() . '.' . $type_class::getForeignKeyField();
        $ids   = $config->getTypesIds();

        return $config->isTypesExclude() ? ['NOT' => [$field => $ids]] : [$field => $ids];
    }

    /** @return string[] Nombres de los subtipos del filtro */
    private function getTypeNames(?Question $question): array
    {
        $type_class = self::getTypeClass($this->getItemtype($question));
        $names      = [];
        foreach ($this->getConfig($question)->getTypesIds() as $id) {
            $names[] = ($id === 0 || $type_class === null)
                ? __('Empty')
                : Dropdown::getDropdownName($type_class::getTable(), $id);
        }
        return $names;
    }

    #[Override]
    public function getName(): string
    {
        return 'Varios activos';
    }

    #[Override]
    public function getIcon(): string
    {
        return 'ti ti-stack-2';
    }

    #[Override]
    public function getCategory(): QuestionTypeCategoryInterface
    {
        return QuestionTypeCategory::ITEM;
    }

    #[Override]
    public function getWeight(): int
    {
        return 15;
    }

    #[Override]
    public function getExtraDataConfigClass(): ?string
    {
        return VariosActivosConfig::class;
    }

    #[Override]
    public function validateExtraDataInput(array $input): bool
    {
        if (
            !isset($input[VariosActivosConfig::ITEMTYPE])
            || !in_array($input[VariosActivosConfig::ITEMTYPE], $this->getAllowedItemtypes(), true)
        ) {
            return false;
        }
        // Filtro por subtipo: solo IDs numéricos válidos
        $ids = $input[VariosActivosConfig::TYPES_IDS] ?? [];
        $ids = is_string($ids) ? array_filter(explode(',', $ids), 'strlen') : $ids;
        return is_array($ids) && count($ids) === count(VariosActivosConfig::parseIds($ids));
    }

    #[Override]
    public function getSubTypes(): array
    {
        return Dropdown::buildItemtypesDropdownOptions([__('Assets') => $this->getAllowedItemtypes()]) ?? [];
    }

    #[Override]
    public function getSubTypeFieldName(): string
    {
        return VariosActivosConfig::ITEMTYPE;
    }

    #[Override]
    public function getSubTypeFieldAriaLabel(): string
    {
        return __('Select an itemtype');
    }

    #[Override]
    public function getSubTypeDefaultValue(?Question $question): ?string
    {
        return $this->getItemtype($question);
    }

    #[Override]
    public function formatDefaultValueForDB(mixed $value): ?string
    {
        return null; // Sin valor por defecto
    }

    #[Override]
    public function renderAdministrationTemplate(?Question $question): string
    {
        // El filtro por subtipo viaja en campos ocultos para conservarse al guardar desde el editor
        $template = <<<TWIG
            <input class="form-control" type="text" disabled
                value="{{ hint }}" aria-label="{{ hint }}">
            {% if types_ids is not empty %}
                <input type="hidden" name="types_ids" value="{{ types_ids }}" data-glpi-form-editor-specific-question-extra-data>
                <input type="hidden" name="types_exclude" value="{{ types_exclude }}" data-glpi-form-editor-specific-question-extra-data>
            {% endif %}
TWIG;

        $config = $this->getConfig($question);
        $hint   = 'El usuario podrá seleccionar uno o varios activos del tipo elegido';
        if ($config->getTypesIds() !== []) {
            $hint .= ($config->isTypesExclude() ? '. Excepto tipo: ' : '. Solo tipo: ')
                . implode(', ', $this->getTypeNames($question));
        }

        return TemplateRenderer::getInstance()->renderFromStringTemplate($template, [
            'hint'          => $hint,
            'types_ids'     => implode(',', $config->getTypesIds()),
            'types_exclude' => (int) $config->isTypesExclude(),
        ]);
    }

    #[Override]
    public function renderEndUserTemplate(Question $question): string
    {
        $itemtype = $this->getItemtype($question);

        $template = <<<TWIG
            {% import 'components/form/fields_macros.html.twig' as fields %}
            {% set options = {
                'no_label'    : true,
                'multiple'    : true,
                'width'       : '100%',
                'mb'          : '',
                'addicon'     : false,
                'comments'    : false,
                'aria_label'  : aria_label,
            } %}
            {% if displaywith is not empty %}
                {% set options = options|merge({'displaywith': displaywith}) %}
            {% endif %}
            {% if condition is not empty %}
                {% set options = options|merge({'condition': condition}) %}
            {% endif %}
            {{ fields.dropdownField(itemtype, question.getEndUserInputName(), [], '', options) }}
TWIG;

        // getDisplayWith() está disponible desde GLPI 11.0.7
        $displaywith = method_exists(Dropdown::class, 'getDisplayWith') ? Dropdown::getDisplayWith($itemtype) : [];
        // Mostrar el subtipo (Escritorio, Laptop, Servidor...) junto al nombre de cada activo
        if (($type_class = self::getTypeClass($itemtype)) !== null) {
            array_unshift($displaywith, $type_class::getForeignKeyField());
        }

        return TemplateRenderer::getInstance()->renderFromStringTemplate($template, [
            'question'    => $question,
            'itemtype'    => $itemtype,
            'aria_label'  => $question->fields['name'],
            'displaywith' => $displaywith,
            'condition'   => $this->getTypeCondition($question),
        ]);
    }

    /**
     * Valida y depura los IDs enviados en una única consulta indexada:
     * - Verifica existencia real en la tabla del activo.
     * - Aplica aislamiento de entidades activas del usuario (prevención IDOR).
     * - Excluye activos en papelera o plantillas.
     * - Aplica el filtro por subtipo si está configurado.
     */
    #[Override]
    public function prepareEndUserAnswer(Question $question, mixed $answer): mixed
    {
        $itemtype = $this->getItemtype($question);
        if (!is_array($answer)) {
            $answer = [$answer];
        }

        $items = [];
        foreach ($answer as $items_id) {
            if (!is_numeric($items_id) || (int) $items_id <= 0) {
                continue;
            }
            $id         = (int) $items_id;
            $items[$id] = [
                'itemtype' => $itemtype,
                'items_id' => $id,
            ];
        }

        if ($items === []) {
            return [];
        }

        global $DB;
        $table = $itemtype::getTable();
        $obj   = getItemForItemtype($itemtype);

        $where = ["$table.id" => array_keys($items)];
        if ($obj !== false && $obj->maybeDeleted()) {
            $where["$table.is_deleted"] = 0;
        }
        if ($obj !== false && $obj->maybeTemplate()) {
            $where["$table.is_template"] = 0;
        }
        if ($obj !== false && $obj->isEntityAssign()) {
            $where += getEntitiesRestrictCriteria($table);
        }
        $where += $this->getTypeCondition($question);

        $validos = [];
        $it = $DB->request([
            'SELECT' => ["$table.id"],
            'FROM'   => $table,
            'WHERE'  => $where,
        ]);
        foreach ($it as $row) {
            $validos[(int) $row['id']] = true;
        }

        return array_values(array_intersect_key($items, $validos));
    }

    /**
     * Formatea la respuesta en texto legible agrupando por itemtype (1 consulta por tipo,
     * evitando consultas N+1 cuando se seleccionan decenas de activos).
     */
    #[Override]
    public function formatRawAnswer(mixed $answer, Question $question): string
    {
        if (!is_array($answer) || $answer === []) {
            return '';
        }

        global $DB;
        $allowed = $this->getAllowedItemtypes();
        $porTipo = [];
        $orden   = [];

        foreach ($answer as $value) {
            if (
                !is_array($value)
                || !isset($value['itemtype'], $value['items_id'])
                || !in_array($value['itemtype'], $allowed, true)
                || !is_a($value['itemtype'], CommonDBTM::class, true)
            ) {
                continue;
            }
            $id = (int) $value['items_id'];
            if ($id <= 0) {
                continue;
            }
            $porTipo[$value['itemtype']][$id] = true;
            $orden[]                          = [$value['itemtype'], $id];
        }

        $nombresPorClave = [];
        foreach ($porTipo as $itemtype => $idsMap) {
            $table     = $itemtype::getTable();
            $nameField = $itemtype::getNameField();
            $it        = $DB->request([
                'SELECT' => ['id', $nameField],
                'FROM'   => $table,
                'WHERE'  => ['id' => array_keys($idsMap)],
            ]);
            foreach ($it as $row) {
                $id    = (int) $row['id'];
                $label = trim((string) ($row[$nameField] ?? ''));
                $nombresPorClave["$itemtype:$id"] = $label !== '' ? $label : "$itemtype #$id";
            }
        }

        $names = [];
        foreach ($orden as [$itemtype, $id]) {
            $key = "$itemtype:$id";
            if (isset($nombresPorClave[$key])) {
                $names[] = $nombresPorClave[$key];
            }
        }

        return implode(', ', $names);
    }

    #[Override]
    public function getConditionHandlers(?JsonFieldInterface $question_config): array
    {
        // Soporta visibilidad condicional y "está vacío / no está vacío"
        return [
            new VisibilityConditionHandler(),
            new EmptyConditionHandler($this, $question_config),
        ];
    }
}
