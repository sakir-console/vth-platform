<?php

use App\Modules\Curriculum\Support\PrerequisiteGraph;

/*
| Pure unit tests of the acyclic prerequisite graph (spec §5.4). An edge
| [concept, requires] means the concept requires the other one.
*/

it('accepts an empty graph, a chain and a diamond', function () {
    expect(PrerequisiteGraph::cycle([]))->toBeNull()
        ->and(PrerequisiteGraph::cycle([['division', 'multiplication'], ['multiplication', 'times_tables']]))->toBeNull()
        ->and(PrerequisiteGraph::cycle([['d', 'b'], ['d', 'c'], ['b', 'a'], ['c', 'a']]))->toBeNull();
});

it('reports a three-concept cycle along its edges, the first key repeated at the end', function () {
    expect(PrerequisiteGraph::cycle([['a', 'b'], ['b', 'c'], ['c', 'a']]))->toBe(['a', 'b', 'c', 'a']);
});

it('reports the same cycle whatever the order of the edges', function () {
    $edges = [['times_tables', 'division'], ['division', 'multiplication'], ['multiplication', 'times_tables']];

    expect(PrerequisiteGraph::cycle($edges))->toBe(['division', 'multiplication', 'times_tables', 'division'])
        ->and(PrerequisiteGraph::cycle(array_reverse($edges)))->toBe(['division', 'multiplication', 'times_tables', 'division']);
});

it('finds a two-concept cycle and a cycle behind an acyclic part', function () {
    expect(PrerequisiteGraph::cycle([['x', 'y'], ['y', 'x']]))->toBe(['x', 'y', 'x'])
        ->and(PrerequisiteGraph::cycle([['a', 'b'], ['b', 'c'], ['c', 'd'], ['d', 'b']]))->toBe(['b', 'c', 'd', 'b']);
});

it('reports a self edge as a cycle', function () {
    expect(PrerequisiteGraph::cycle([['a', 'a']]))->toBe(['a', 'a']);
});
