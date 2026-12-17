<?php

declare(strict_types=1);

namespace Give\Framework\ListTable;

use Give\Framework\ListTable\Concerns\Columns;
use Give\Framework\ListTable\Exceptions\ColumnIdCollisionException;
use Give\Framework\Models\Model;
use Give\Framework\Support\Contracts\Arrayable;
use Give\Log\Log;
use Throwable;

/**
 * @since 2.24.0
 */
abstract class ListTable implements Arrayable
{
    use Columns;

    /**
     * @var array
     */
    private $items = [];

    /**
     * @since 4.0.0
     * @var array|object
     */
    private $data = [];

    /**
     * @since 2.24.0
     *
     * @throws ColumnIdCollisionException
     */
    public function __construct()
    {
        $this->addColumns(...$this->getDefaultColumns());
    }

    /**
     * Get table ID
     *
     * @since 2.24.0
     */
    abstract public function id(): string;

    /**
     * Define table columns
     *
     * @since 2.24.0
     *
     * @return ModelColumn[]
     */
    abstract protected function getDefaultColumns(): array;

    /**
     * Define default visible table columns
     *
     * @since 2.24.0
     *
     * @return string[]
     */
    abstract protected function getDefaultVisibleColumns(): array;

    /**
     * Get table definitions
     *
     * @since 4.21.0 Add the status vocabulary when the table has one.
     * @since 2.24.0
     *
     * @return array
     */
    public function toArray(): array
    {
        $schema = [
            'id' => $this->id(),
            'columns' => $this->getColumnsArray(),
        ];

        $statuses = $this->statuses();

        if ($statuses !== null) {
            $schema['statuses'] = $statuses->toArray();
        }

        return $schema;
    }

    /**
     * The statuses of the table's entity, for the status badge and the Status filter. Null when the
     * entity has no status.
     *
     * @since 4.21.0
     */
    protected function statuses(): ?StatusVocabulary
    {
        return null;
    }

    /**
     * Set table items
     *
     * @since 4.21.0 Add the "rawValues" key to rows that have raw values.
     * @since 2.24.0
     *
     * @param array $items
     * @param string $locale
     *
     * @return void
     */
    public function items(array $items, string $locale = '')
    {
        $data = [];

        $columns = $this->getColumns();

        foreach ($items as $model) {
            $row = [];
            $rawValues = [];

            foreach ($columns as $column) {
                if ($column->isUsingListTableData()) {
                    $column->setListTableData($this->getData());
                }

                $row[$column::getId()] = $this->safelyGetCellValue($column, $model, $locale, $rawValue);

                if ($rawValue !== null) {
                    $rawValues[$column::getId()] = $rawValue;
                }
            }

            if ($rawValues) {
                $row['rawValues'] = $rawValues;
            }

            $data[] = $row;
        }

        $this->items = $data;
    }

    /**
     * @since 2.24.0
     *
     * @return array
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * @since 4.0.0
     *
     * @param array|object $data
     *
     * @return ListTable
     */
    public function setData($data): ListTable
    {
        $this->data = $data;

        return $this;
    }

    /**
     * @since 4.0.0
     *
     * @return array|object
     */
    public function getData()
    {
        return $this->data;
    }

    /**
     * Safely retrieves the cell value for a column. If an exception is thrown, it will be logged and the cell value
     * will be a human-readable error message. This is to prevent fatal errors from breaking the entire table.
     *
     * @since 4.21.0 Read the raw value in the same try, so a throwing column has neither.
     * @since 4.19.0 Catch Throwable so a TypeError from a third-party cell filter costs one cell, not the request.
     * @since 2.24.1
     *
     * @param mixed $rawValue Set to the column's raw value, or null when it has none.
     *
     * @return mixed
     */
    private function safelyGetCellValue(ModelColumn $column, Model $model, string $locale, &$rawValue = null)
    {
        $rawValue = null;

        try {
            /**
             * @since 3.16.0
             */
            do_action("givewp_list_table_cell_value_{$column::getId()}_before", $column, $model, $locale);

            /**
             * @since 3.16.0
             */
            $cellValue = apply_filters(
                "givewp_list_table_cell_value_{$column::getId()}",
                $column->getCellValue($model, $locale),
                $column,
                $model,
                $locale
            );

            $rawValue = $column->getRawValue($model);
        } catch (Throwable $exception) {
            Log::error(
                sprintf(
                    'Error while rendering column "%s" for table "%s".',
                    $column::getId(),
                    $this->id()
                ),
                [
                    'column' => $column::getId(),
                    'table' => $this->id(),
                    'model' => $model->toArray(),
                    'exception' => $exception->getMessage(),
                ]
            );

            $rawValue = null;

            $cellValue = sprintf(
                /* translators: %s: URL of the logs page */
                __(
                    'Something went wrong, more in detail in <a href="%s">logs</a>',
                    'give'
                ),
                admin_url('edit.php?post_type=give_forms&page=give-tools&tab=logs')
            );
        }

        return $cellValue;
    }
}

