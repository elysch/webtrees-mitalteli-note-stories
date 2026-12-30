<?php

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Webtrees;
use ReflectionMethod;
use Throwable;

/**
 * Differences between webtrees 2.0, 2.1, 2.2 and 2.3.
 */
final class Compat
{
    public static function make(string $class)
    {
        return version_compare(Webtrees::VERSION, '2.2.0', '>=') ? Registry::container()->get($class) : app($class);
    }

    /** URL of a module action. webtrees 2.3 names its routes after the handler class. */
    public static function route(array $parameters): string
    {
        $name = version_compare(Webtrees::VERSION, '2.3.0-dev', '>=') ? 'Fisharebest\\Webtrees\\Http\\RequestHandlers\\ModuleAction' : 'module';

        return route($name, $parameters);
    }

    /** URL of a page of webtrees: request handlers up to 2.2, controllers (with other names) in 2.3. */
    public static function coreRoute(string $handler, string $controller): string
    {
        $class = version_compare(Webtrees::VERSION, '2.3.0-dev', '>=') ? 'Controllers\\' . $controller : 'RequestHandlers\\' . $handler;

        return route('Fisharebest\\Webtrees\\Http\\' . $class);
    }

    /** webtrees 2.3 has its own query builder instead of Illuminate. */
    private static function query(string $table)
    {
        if (class_exists('Fisharebest\\Collection\\Collection')) {
            return call_user_func_array(['Fisharebest\\Webtrees\\DB', 'query'], ['table' => $table]);
        }

        $db = class_exists('Fisharebest\\Webtrees\\DB') ? 'Fisharebest\\Webtrees\\DB' : 'Illuminate\\Database\\Capsule\\Manager';

        return $db::table($table);
    }

    private static function where($query, array $where)
    {
        foreach ($where as $column => $value) {
            if (method_exists($query, 'whereEqual')) {
                $query = $query->whereEqual($column, $value);
            } else {
                $query = $query->where($column, '=', $value);
            }
        }

        return $query;
    }

    /** @return array<int,object> */
    public static function rows(string $table, array $where, string $order = ''): array
    {
        if (class_exists('Fisharebest\\Collection\\Collection')) {
            $db    = 'Fisharebest\\Webtrees\\DB';
            $query = self::where($db::query()->select('*')->from($table), $where);
        } else {
            $query = self::where(self::query($table), $where);
        }

        $rows = [];

        foreach ($query->get() as $row) {
            $rows[] = $row;
        }

        // Sorted here: orderBy() has a different signature in webtrees 2.3.
        if ($order !== '') {
            usort($rows, static function (object $x, object $y) use ($order): int {
                return strnatcmp((string) $x->$order, (string) $y->$order);
            });
        }

        return $rows;
    }

    /** Same method in Illuminate and in the query builder of webtrees 2.3. */
    public static function insert(string $table, array $values, string $id_column): int
    {
        return (int) self::query($table)->insertGetId($values, $id_column);
    }

    public static function update(string $table, array $where, array $values): void
    {
        self::where(self::query($table), $where)->update($values);
    }

    public static function exception(string $name): Throwable
    {
        foreach (['Fisharebest\\Webtrees\\Http\\Exceptions\\', 'Fisharebest\\Webtrees\\Exceptions\\'] as $namespace) {
            $class = $namespace . $name;

            if (class_exists($class)) {
                return new $class();
            }
        }

        return new \RuntimeException($name);
    }

    /** Markdown to safe HTML (webtrees escapes raw HTML and refuses unsafe links). */
    public static function markdown(string $text, Tree $tree): string
    {
        $factory = Registry::markdownFactory();
        $first   = (new ReflectionMethod($factory, 'markdown'))->getParameters()[0]->getName();

        if ($first !== 'tree') {
            return $factory->markdown($text, $tree);
        }

        // webtrees 2.0: the factory returns a converter, and line breaks must be added.
        $html = (string) $factory->markdown($tree)->convertToHtml($text);

        return (string) preg_replace_callback('/<p>.*?<\/p>/s', static function (array $match): string {
            return str_replace("\n", "<br>\n", $match[0]);
        }, $html);
    }
}
