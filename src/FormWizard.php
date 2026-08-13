<?php

namespace Formcraft;

use Illuminate\Support\Facades\Session;

/**
 * Drives a sequence of FormProcessor "steps" as a single wizard: each
 * step is validated and stashed in the session before moving on to the
 * next, and the data from every completed step is available once the
 * wizard is done.
 *
 * Usage:
 *
 *   $wizard = new FormWizard('signup', [
 *       'account' => AccountStepForm::class,
 *       'profile' => ProfileStepForm::class,
 *       'billing' => BillingStepForm::class,
 *   ]);
 *
 *   $wizard->currentStep();                // 'account' (first incomplete step)
 *   $wizard->form();                       // that step's FormProcessor, pre-filled
 *                                           // with whatever was submitted for it before
 *
 *   // on submit:
 *   if ($wizard->submitStep($request->all(), $request->allFiles())) {
 *       return redirect()->route('signup', $wizard->currentStep());
 *   }
 *   // failed - form() will pick the errors back up from old() input on
 *   // the next request if you redirect(); for a step with a file input,
 *   // prefer rendering $wizard->lastForm() directly instead of
 *   // redirecting, since a redirect can't carry an uploaded file with it.
 *
 *   // once isComplete():
 *   $allData = $wizard->allData(); // ['account' => [...], 'profile' => [...], ...]
 */
class FormWizard
{
    private string $sessionKey;

    /** @var array<string, class-string<FormProcessor>> */
    private array $steps;

    private ?FormProcessor $lastForm = null;

    public function __construct(string $wizardKey, array $steps)
    {
        $this->sessionKey = "form_wizard.{$wizardKey}";
        $this->steps = $steps;

        if (!Session::has($this->sessionKey)) {
            Session::put($this->sessionKey, ['completed' => [], 'data' => []]);
        }
    }

    /** @return string[] every step key, in the order they were configured. */
    public function stepKeys(): array
    {
        return array_keys($this->steps);
    }

    public function completedSteps(): array
    {
        return Session::get("{$this->sessionKey}.completed", []);
    }

    /** The first step that hasn't been completed yet, or null once every step is done. */
    public function currentStep(): ?string
    {
        foreach ($this->stepKeys() as $key) {
            if (!in_array($key, $this->completedSteps())) {
                return $key;
            }
        }

        return null;
    }

    public function isComplete(): bool
    {
        return $this->currentStep() === null;
    }

    /**
     * The FormProcessor instance for $step (or the current step, if
     * omitted), pre-filled with whatever was previously submitted for it.
     *
     * If the session has old input flashed (i.e. we've just been
     * redirected back from a failed submitStep() via back()->withInput()),
     * that data is re-validated here too - otherwise a fresh, unvalidated
     * instance built after a redirect would never show its field errors,
     * even with $wizard->lastForm()->errors() passed through withErrors().
     */
    public function form(?string $step = null): ?FormProcessor
    {
        $step = $step ?? $this->currentStep();

        if (!$step || !isset($this->steps[$step])) {
            return null;
        }

        $formClass = $this->steps[$step];
        $form = new $formClass();
        $form->initialValue($this->stepData($step));

        if (Session::hasOldInput()) {
            $form->validate(Session::getOldInput());
        }

        return $form;
    }

    /**
     * Validate $data against the current step. On success, the step's
     * values are stashed and the wizard advances; on failure, nothing
     * changes and lastForm()->errors() has the details.
     */
    public function submitStep(array $data, array $files = []): bool
    {
        $step = $this->currentStep();

        if (!$step) {
            return true;
        }

        $form = $this->form($step);
        $form->validate($data, $files);
        $this->lastForm = $form;

        if (!$form->is_validated()) {
            return false;
        }

        $stored = Session::get($this->sessionKey);
        $stored['data'][$step] = $form->values()->toArray();
        $stored['completed'][] = $step;
        $stored['completed'] = array_values(array_unique($stored['completed']));
        Session::put($this->sessionKey, $stored);

        return true;
    }

    /** The form instance from the most recent submitStep() call (whether it passed or failed). */
    public function lastForm(): ?FormProcessor
    {
        return $this->lastForm;
    }

    private function stepData(string $step): array
    {
        return Session::get("{$this->sessionKey}.data.{$step}", []);
    }

    /** Every completed step's stored values, keyed by step. */
    public function allData(): array
    {
        return Session::get("{$this->sessionKey}.data", []);
    }

    /**
     * Jump back to $step, marking it and every step after it as
     * not-completed again (their stored data is left in place so the
     * step still pre-fills, but re-submitting it is required to move
     * forward again).
     */
    public function goToStep(string $step): void
    {
        if (!isset($this->steps[$step])) {
            return;
        }

        $stepIndex = array_search($step, $this->stepKeys());
        $stepsFromHere = array_slice($this->stepKeys(), $stepIndex);

        $stored = Session::get($this->sessionKey);
        $stored['completed'] = array_values(array_diff($stored['completed'], $stepsFromHere));
        Session::put($this->sessionKey, $stored);
    }

    /** Clear all progress and start the wizard over. */
    public function reset(): void
    {
        Session::put($this->sessionKey, ['completed' => [], 'data' => []]);
    }
}
