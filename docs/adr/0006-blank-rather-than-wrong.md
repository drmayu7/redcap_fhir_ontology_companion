# A blank filled field is better than a wrong one

When a lookup fails, fields that still match the current code are left alone, so an outage never erases good data. Fields known to belong to a different code are blanked, because an old term beside a new code misleads the reader and a blank is repaired by the backfill. Tagged fields belong to the module: text typed or imported into them is not protected, though it may stay until the code changes or someone runs a refresh.
