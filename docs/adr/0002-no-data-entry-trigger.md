# No Data Entry Trigger or streaming write-back

Terms are filled from inside REDCap by this module, not by an outside service listening to REDCap's Data Entry Trigger. The trigger is fire-and-forget: it has no retries, its payload has no field values, and it needs extra infrastructure to receive it and write back through the API. Anything the module misses when a form is saved is picked up by the backfill.
