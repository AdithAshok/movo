<?php

namespace App\Domain\Ai\Http;

use App\Domain\Ai\Models\AiRequest;
use App\Domain\Ai\MovoAi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The MOVO AI page: ask a question, see the answer with the reports it came from. */
class AiController
{
    public function index(Request $request): View
    {
        return view('ai.index', [
            'enabled' => MovoAi::enabled(),
            'history' => AiRequest::where('user_id', $request->user()->id)->latest()->limit(20)->get(),
            'used' => MovoAi::tokensThisMonth(),
            'allowance' => (int) config('services.anthropic.monthly_tokens'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(MovoAi::enabled(), 404);
        $data = $request->validate(['question' => ['required', 'string', 'min:5', 'max:500']], ['question.required' => 'Type a question.']);
        if ((int) ini_get('max_execution_time') > 0) {
            set_time_limit(180);   // a question can take several tool rounds; never add a limit where there is none (CLI, tests)
        }

        MovoAi::ask($request->user(), $data['question']);

        return to_route('ai.index');
    }
}
