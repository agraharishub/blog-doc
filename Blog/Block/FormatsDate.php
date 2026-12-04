<?php
namespace Eighteentec\Blog\Block;

/**
 * Shared date formatting for blog blocks: renders API date strings as "12 Mar 2025".
 */
trait FormatsDate
{
    /**
     * Format an API date/datetime string as "12 Mar 2025".
     *
     * Returns the original value unchanged when it cannot be parsed, and '' when empty.
     *
     * @param string|null $value
     * @return string
     */
    public function formatBlogDate($value): string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
        try {
            return (new \DateTime($value))->format('j M Y');
        } catch (\Exception $e) {
            return $value;
        }
    }
}
