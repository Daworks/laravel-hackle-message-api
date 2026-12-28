<?php

namespace Daworks\HackleMessage\Responses;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/** 알림톡 템플릿 목록의 한 페이지. */
class TemplateList extends Response implements Countable, IteratorAggregate
{
    /** @var \Daworks\HackleMessage\Responses\Template[] */
    private readonly array $templates;

    /** 현재 페이지 번호. 0부터 시작한다. */
    public readonly int $page;

    public readonly int $size;

    public readonly int $total;

    public readonly int $totalPages;

    public readonly bool $hasNext;

    public function __construct(array $payload)
    {
        parent::__construct($payload);

        $this->templates = Template::collect((array) $this->get('content', []));
        $this->page = (int) $this->get('page.number', 0);
        $this->size = (int) $this->get('page.size', 0);
        $this->total = (int) $this->get('page.totalElements', 0);
        $this->totalPages = (int) $this->get('page.totalPages', 0);
        $this->hasNext = (bool) $this->get('page.hasNext', false);
    }

    /** @return \Daworks\HackleMessage\Responses\Template[] */
    public function templates(): array
    {
        return $this->templates;
    }

    /** 현재 페이지의 템플릿 수. */
    public function count(): int
    {
        return count($this->templates);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->templates);
    }
}
