<?php

// Answers with each reply of the config in turn, then the last one again.

declare(strict_types=1);

return static fn (array $request, int $index, array $replies): array|string => $replies[min($index, count($replies) - 1)];
