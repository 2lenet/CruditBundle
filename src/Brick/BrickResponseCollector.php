<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick;

use Lle\CruditBundle\Contracts\BrickResponseInterface;
use Lle\CruditBundle\Exception\CruditException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\ResetInterface;

class BrickResponseCollector implements ResetInterface
{
    /** @var BrickResponseInterface[] */
    private $responses = [];

    public function add(BrickResponseInterface $response): self
    {
        $this->responses[] = $response;

        return $this;
    }

    /**
     * Called by the kernel between two requests (long-running workers): drops the responses of a request
     * that failed between add() and handle().
     */
    public function reset(): void
    {
        $this->responses = [];
    }

    public function handle(Request $request, Response $response): Response
    {
        $responses = $this->responses;
        $this->responses = [];

        $redirect = [];
        foreach ($responses as $brickRespons) {
            if ($brickRespons->isRedirect()) {
                $redirect[] = $brickRespons;
            }
            $response = $brickRespons->handle($request, $response);
        }
        if (\count($redirect) > 1) {
            throw new CruditException('multi redirection');
        }

        return $response;
    }
}
