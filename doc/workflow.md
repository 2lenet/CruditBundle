Crudit supports Symfony's Workflow component.

### Usage

To enable workflows for a field, you need to set the type :

```php
$status = Field::new("status", WorkflowField::class);
```

And it's done !  
Note that "workflow" also works.

### Roles

The workflows transitions have roles on them.
The role is generated from this pattern : `ROLE_<WORKFLOWNAME>_WF_<TRANSITION>`

Example : ROLE_COMMANDE_CLIENT_WF_TO_EXPEDIEE for the transition `to_expediee` of the workflow `commande_client`
> Hyphens `-` in the transition name are replaced by underscores `_`, the workflow name is only uppercased.

The role is checked first, before the resource is loaded.
The role is checked again with the resource. A voter can use this check to refuse a transition for one object, but not with Symfony's default access decision strategy (`affirmative`): the RoleVoter grants access as soon as the user has the role. Use `unanimous`, or `priority` with your voter registered with a higher priority than the RoleVoter (245).
Another option is to give the role to no one and let your voter handle the `ROLE_<WORKFLOWNAME>_WF_<TRANSITION>` attribute. Your voter must then grant this attribute without a subject (first check, before the resource is loaded), then decide on the object (second check): a `supports()` that requires `$subject instanceof YourEntity` would refuse the first check.
The same check (with the resource) filters the transitions displayed by the WorkflowField.
In a list, this check runs for each row and each transition: keep such a voter cheap (no query per call).
The transition must belong to the workflow, and it is applied only on this workflow.

#### Behavior change

- The `name` parameter (workflow name) is required in the URL of the `workflowtransition` route: without it, the route answers 404.
  The WorkflowField always sends it; check the links to this route that you build yourself.
- A transition is applied only on the named workflow. It is no longer applied on the other workflows of the entity that have a transition with the same name.
- The `workflowtransition` route only accepts POST, with the CSRF token `crudit`: a link to this route answers 405. See [CSRF protection](csrf.md).

### Several workflows on the same entity

By default, the field uses the first workflow of the entity.
When the entity has several workflows, set the workflow name on **each** WorkflowField :

```php
$statut = Field::new("statut", WorkflowField::class)->setOptions(["name" => "commande_client"]);
$statutRelance = Field::new("statutRelance", WorkflowField::class)->setOptions(["name" => "commande_client_relance"]);
```

### Design

- crudit-wf-dropdown is added on the div that contains the status and the dropdown
- crudit-wf-badge is added on the status
- crudit-wf-state-\<status\> is added on the status
- crudit-wf-transition-\<transition\> is added on the transitions

### Filter

The WorkflowFilterType is available in Crudit.  
You need to pass the workflow of your choice to the filter, like this :

```php
public function __construct(WorkflowInterface $commandStateMachine)
{
    // you may also use the Registry instead of injecting a WorkflowInterface
}

public function getFilters(): array
{
    return [
        WorkflowFilterType::new("state", $this->commandStateMachine),
    ];
 }
```
