# AI usage and conversation history

AI assistance was used for project planning, database/API design, implementation, debugging, tests, visual adjustments, review and documentation. Work was requested and checked incrementally. The author performed local/manual testing, made deployment decisions and verified the final application on alwaysdata. This is an AI-assisted project, not a claim that the code was written without AI.

The assignment's [full conversation history](ai-conversation.md) preserves user prompts and visible assistant responses, including progress messages. It is not a summary. The exporter excludes hidden reasoning, system/developer instructions and tool events; it covers this original session, not unavailable conversations. Text references to attachments are preserved, but the Markdown transcript is not a binary attachment archive. Two automatically attached IDE selections already contain truncation markers in the recorded source; the exporter preserves those original context snippets and does not shorten or reconstruct messages.

## Refresh the transcript

From the author's original local Codex environment, after a response finishes:

```powershell
Set-ExecutionPolicy -Scope Process -ExecutionPolicy RemoteSigned
.\scripts\export-conversation.ps1 -ThreadId 01a21d5e-bff9-7450-b02b-f3c39569a4d9
```

The exporter reads the original session log and regenerates `docs/ai-conversation.md`. It requires that original log; a fresh repository clone alone does not contain it. `-SessionPath` can point to a saved session log. During work, `-FinalResponse` includes the exact response being prepared, which the next export replaces with the actual logged response. The submission-preparation export includes the final handoff.

For a different conversation, choose a separate output such as `-OutputPath docs/ai-conversation-02.md`, or the next unused number. Preserve the original transcript and full messages. Do not replace earlier exchanges with summaries. [AGENTS.md](../AGENTS.md) records these instructions.

## Sensitivity and submission

The current transcript and reachable Git history were checked for high-confidence credential/token/private-key patterns and reviewed for password/hosting references. No live credential exposure was identified. Local Windows paths and public hosting/repository identifiers appear as part of the original conversation; public fixture passwords and invalid demo key examples are intentional test data. Pattern checks cannot prove that every possible secret format is absent.

The transcript remains verbatim; historical implementation states and earlier issues are not rewritten to look current. Current behavior, resolved findings and deployment status belong in the feature guides and [final review](final-review.md). If a real secret is ever discovered, revoke it first and handle sanitization explicitly rather than silently editing the transcript.

Commit the final documentation/transcript after export and provide its repository link or attach the file as required by the assignment. Refresh again if more user/assistant messages are added before submission.
