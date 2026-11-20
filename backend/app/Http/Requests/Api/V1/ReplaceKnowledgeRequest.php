<?php

namespace App\Http\Requests\Api\V1;

/** PUT requires every editable attribute; PATCH uses sometimes in the base class. */
class ReplaceKnowledgeRequest extends BaseKnowledgeRequest {}
