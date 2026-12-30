<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\HistoryBrick;

use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Loggable\Entity\LogEntry;
use Lle\CruditBundle\Brick\AbstractBasicBrickFactory;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Provider\ConfigProvider;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Workflow\MarkingProperty;
use Lle\CruditUiBundle\Format\Formatter;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Workflow\Registry;

/**
 * The history of a record, read from Gedmo Loggable: one entry per log entry, the most recent first, with the record
 * of `otherEntities` merged. An entry gives its action (create, update, remove), whether it is a transition (the
 * property of the marking of a workflow of the record changed), its author, its date and its changes: for each field,
 * the value after (the one of the log entry) and the value before. The value of the marking of a workflow has the type
 * `workflow_state`: the template shows the label of the state. Gedmo keeps only the value after: the value before
 * is the last one of the field in the previous log entries of the same record (none at the creation, or when the field
 * was not versioned yet). A field empty before and after (at the creation) is left out. Dates and numbers are in the
 * format of the locale.
 */
class HistoryFactory extends AbstractBasicBrickFactory
{
    private const array DATETIME_TYPES = ["datetime", "datetime_immutable", "datetimetz", "datetimetz_immutable"];
    private const array NUMBER_TYPES = ["integer", "smallint", "bigint", "decimal", "float", "smallfloat"];

    private EntityManagerInterface $em;

    public function __construct(
        ResourceResolver $resourceResolver,
        RequestStack $requestStack,
        EntityManagerInterface $em,
        private ConfigProvider $configProvider,
        private Formatter $formatter,
        private ?Registry $workflowRegistry = null,
    ) {
        parent::__construct($resourceResolver, $requestStack);

        $this->em = $em;
    }

    public function support(BrickConfigInterface $brickConfigurator): bool
    {
        return (HistoryConfig::class === get_class($brickConfigurator));
    }

    public function buildView(BrickConfigInterface $brickConfigurator): BrickView
    {
        $view = new BrickView($brickConfigurator);
        if ($brickConfigurator instanceof HistoryConfig) {
            $view
                ->setTemplate($brickConfigurator->getTemplate() ?? "@LleCrudit/brick/history")
                ->setData([
                    "history" => $this->getLogEntries($brickConfigurator),
                    'title' => $brickConfigurator->getTitle(),
                    'titleCss' => $brickConfigurator->getTitleCss(),
                ])
                ->setConfig($brickConfigurator->getConfig($this->getRequest()));
        }

        return $view;
    }

    private function getLogEntries(BrickConfigInterface $brickConfigurator): array
    {
        $mainDatasource = $brickConfigurator->getDataSource();
        $mainId = $this->getRequest()->attributes->get("id");
        /** @var object $item */
        $item = $mainDatasource->get($mainId);
        $logs = [];
        if ($brickConfigurator instanceof HistoryConfig) {
            $logs = $this->getLogEntriesDatasource($item, $brickConfigurator, false, $this->getDeniedProperties($brickConfigurator));
            $options = $brickConfigurator->getOptions();
            if (array_key_exists('otherEntities', $options)) {
                foreach ($options['otherEntities'] as $ds) {
                    $method = $ds["method"];
                    $obj = $item->$method();
                    if ($obj !== null) {
                        $subId = (string)$obj->getId();
                        $subitem = $ds["datasource"]->get($subId);
                        $logs2 = $this->getLogEntriesDatasource($subitem, $brickConfigurator, true);
                        $logs = array_merge($logs, $logs2);
                    }
                }
            }
        }

        // the most recent first; at the same second (a creation and its first change, an import), the last written
        usort($logs, function ($a, $b) {
            return $b['log']->getLoggedAt()->getTimestamp() <=> $a['log']->getLoggedAt()->getTimestamp()
                ?: $b['log']->getId() <=> $a['log']->getId();
        });

        return $logs;
    }

    /**
     * Properties the user may not see: the history must not give back the old values of a field
     * that the other screens hide with its role.
     *
     * @return string[]
     */
    private function getDeniedProperties(HistoryConfig $config): array
    {
        return $this->resourceResolver->getDeniedFieldNamesOfCrud($config->getCrudConfig());
    }

    /** @param string[] $deniedProperties */
    private function getLogEntriesDatasource(object $item, HistoryConfig $config, bool $other, array $deniedProperties = []): array
    {
        /** @var class-string<object> $logClass */
        $logClass = $config->getLogEntryClassName() ?? LogEntry::class;
        // @phpstan-ignore-next-line
        $logs = $this->em->getRepository($logClass)->getLogEntries($item);
        $metadata = $this->em->getClassMetadata(get_class($item));
        $history = [];
        $marking = $this->markingProperties($item);
        // the value before is the last one of the previous log entries: from the oldest to the most recent
        $previous = [];

        /** @var LogEntry $log */
        foreach (array_reverse($logs) as $log) {
            $data = [];
            if ($log->getData()) {
                /** @var class-string $objectClass */
                $objectClass = $log->getObjectClass();
                $metadata = $this->em->getClassMetadata($objectClass);
                foreach ($log->getData() as $property => $value) {
                    if (in_array($property, $deniedProperties, true)) {
                        continue;
                    }
                    if (is_array($value) && isset($value['date'], $value['timezone'])) {
                        // since DBAL4 dropped the "array" type, LogEntry::$data is stored as JSON:
                        // the \DateTime Gedmo puts in it are read back as arrays
                        $value = new \DateTime($value['date'] . ' ' . $value['timezone']);
                    }
                    if ($value instanceof \UnitEnum) {
                        // an enum of an entry written by DBAL 3 (serialize()): its value, as in JSON
                        $value = $value instanceof \BackedEnum ? $value->value : $value->name;
                    }
                    $type = $metadata->getTypeOfField($property);
                    $result = $value;
                    $class = false;
                    if ($metadata->hasAssociation($property) && is_array($value) && $value) {
                        $type = $metadata->isSingleValuedAssociation($property) ? "single_assoc" : "multi_assoc";
                        $association = $metadata->getAssociationMapping($property);
                        /** @var class-string $targetEntity */
                        $targetEntity = $association['targetEntity'];

                        $subItem = $this->em->getRepository($targetEntity)->findOneBy($value);
                        if ($subItem) {
                            $class = get_class($subItem);
                            /** @var \Stringable $subItem */
                            $result = (string)$subItem;
                            $namespace = $this->em->getClassMetadata($class)->getName();
                            $class = explode("\\", $namespace);
                        } else {
                            $result = "?";
                        }
                    } elseif ($type === "boolean" || is_bool($value)) {
                        // null: empty, not "No"
                        $result = $value === null ? null : ($value ? "crudit.boolean.yes" : "crudit.boolean.no");
                    } elseif (\in_array($type, self::NUMBER_TYPES, true) && is_numeric($value)) {
                        // in the format of the locale; a decimal keeps its scale (450.00 is "450.00", not "450")
                        $scale = $type === "decimal" ? ($metadata->getFieldMapping($property)['scale'] ?? null) : null;
                        $result = $this->formatter->number(
                            $value,
                            is_int($scale) ? ['min_fraction_digit' => $scale, 'max_fraction_digit' => $scale] : [],
                        );
                    } elseif (\in_array($type, ["date", "date_immutable"], true)) {
                        // a date alone keeps its day: no conversion to the timezone of Twig
                        $result = $value ? $this->formatter->date($value, 'short', timezone: false) : "";
                    } elseif (\in_array($type, ["time", "time_immutable"], true)) {
                        $result = $value ? $this->formatter->time($value, 'medium', timezone: false) : "";
                    } elseif (\in_array($type, self::DATETIME_TYPES, true) || $value instanceof \DateTimeInterface) {
                        // in the timezone of Twig, as the date of the log entry
                        $result = $value ? $this->formatter->datetime($value, 'short', 'medium') : "";
                    } elseif (is_array($value)) {
                        $result = implode(", ", $value);
                    }

                    if (\in_array($property, $marking, true) && is_string($value)) {
                        // a state of a workflow: its label `wf.state.<place>` in the template, as WorkflowField
                        $type = "workflow_state";
                    }
                    $data[$property] = [
                        "value" => $result,
                        "type" => $type,
                        "raw" => $value,
                    ];
                    if ($class) {
                        $data[$property] = array_merge($data[$property], [
                            'classname' => strtolower(end($class)),
                            'crudConfig' => $this->configProvider->getConfigurator(strtoupper(end($class))),
                        ]);
                    }
                }
            }
            $changes = [];
            foreach ($data as $property => $after) {
                $before = $previous[$property] ?? null;
                $previous[$property] = $after;
                // empty before and after (a field without value at the creation): nothing to show
                if (!self::isEmpty($before) || !self::isEmpty($after)) {
                    $changes[$property] = ['before' => $before, 'after' => $after];
                }
            }
            $history[] = [
                "log" => $log,
                "id" => $log->getId(),
                "action" => $log->getAction(),
                "transition" => $log->getAction() === 'update' && [] !== array_intersect(array_keys($data), $marking),
                "author" => $log->getUsername(),
                "date" => $log->getLoggedAt(),
                "entity" => basename(str_replace('\\', '/', (string) $log->getObjectClass())),
                "other" => $other,
                "changes" => $changes,
            ];
        }

        return array_reverse($history);
    }

    /**
     * @param array{value: mixed, raw: mixed}|null $value
     */
    private static function isEmpty(?array $value): bool
    {
        return $value === null || \in_array($value['raw'], [null, '', []], true);
    }

    /**
     * The properties where the workflows of the record keep their marking.
     *
     * @return list<string>
     */
    private function markingProperties(object $item): array
    {
        if ($this->workflowRegistry === null) {
            return [];
        }

        return array_values(array_filter(array_map(
            MarkingProperty::of(...),
            $this->workflowRegistry->all($item),
        )));
    }
}
