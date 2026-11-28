<?php

namespace Sevak88\Admin\Http\Requests;

use Sevak88\Admin\Fields\FieldContext;
use Sevak88\Admin\RecordAction;

class StoreRecordRequest extends RecordRequest
{
    public function authorize(): bool
    {
        return $this->adminResource()->allows(RecordAction::Create);
    }

    protected function context(): FieldContext
    {
        return FieldContext::Create;
    }
}
