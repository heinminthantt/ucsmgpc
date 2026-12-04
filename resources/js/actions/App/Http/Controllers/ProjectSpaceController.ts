import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition, applyUrlDefaults } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\ProjectSpaceController::page
* @see app/Http/Controllers/ProjectSpaceController.php:26
* @route '/projects/{project}/space'
*/
export const page = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: page.url(args, options),
    method: 'get',
})

page.definition = {
    methods: ["get","head"],
    url: '/projects/{project}/space',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\ProjectSpaceController::page
* @see app/Http/Controllers/ProjectSpaceController.php:26
* @route '/projects/{project}/space'
*/
page.url = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { project: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { project: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            project: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        project: typeof args.project === 'object'
        ? args.project.id
        : args.project,
    }

    return page.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\ProjectSpaceController::page
* @see app/Http/Controllers/ProjectSpaceController.php:26
* @route '/projects/{project}/space'
*/
page.get = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: page.url(args, options),
    method: 'get',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::page
* @see app/Http/Controllers/ProjectSpaceController.php:26
* @route '/projects/{project}/space'
*/
page.head = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: page.url(args, options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::page
* @see app/Http/Controllers/ProjectSpaceController.php:26
* @route '/projects/{project}/space'
*/
const pageForm = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
    action: page.url(args, options),
    method: 'get',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::page
* @see app/Http/Controllers/ProjectSpaceController.php:26
* @route '/projects/{project}/space'
*/
pageForm.get = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
    action: page.url(args, options),
    method: 'get',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::page
* @see app/Http/Controllers/ProjectSpaceController.php:26
* @route '/projects/{project}/space'
*/
pageForm.head = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
    action: page.url(args, {
        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
            _method: 'HEAD',
            ...(options?.query ?? options?.mergeQuery ?? {}),
        }
    }),
    method: 'get',
})

page.form = pageForm

/**
* @see \App\Http\Controllers\ProjectSpaceController::show
* @see app/Http/Controllers/ProjectSpaceController.php:38
* @route '/api/projects/{project}/space'
*/
export const show = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

show.definition = {
    methods: ["get","head"],
    url: '/api/projects/{project}/space',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\ProjectSpaceController::show
* @see app/Http/Controllers/ProjectSpaceController.php:38
* @route '/api/projects/{project}/space'
*/
show.url = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { project: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { project: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            project: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        project: typeof args.project === 'object'
        ? args.project.id
        : args.project,
    }

    return show.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\ProjectSpaceController::show
* @see app/Http/Controllers/ProjectSpaceController.php:38
* @route '/api/projects/{project}/space'
*/
show.get = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::show
* @see app/Http/Controllers/ProjectSpaceController.php:38
* @route '/api/projects/{project}/space'
*/
show.head = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: show.url(args, options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::show
* @see app/Http/Controllers/ProjectSpaceController.php:38
* @route '/api/projects/{project}/space'
*/
const showForm = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
    action: show.url(args, options),
    method: 'get',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::show
* @see app/Http/Controllers/ProjectSpaceController.php:38
* @route '/api/projects/{project}/space'
*/
showForm.get = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
    action: show.url(args, options),
    method: 'get',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::show
* @see app/Http/Controllers/ProjectSpaceController.php:38
* @route '/api/projects/{project}/space'
*/
showForm.head = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
    action: show.url(args, {
        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
            _method: 'HEAD',
            ...(options?.query ?? options?.mergeQuery ?? {}),
        }
    }),
    method: 'get',
})

show.form = showForm

/**
* @see \App\Http\Controllers\ProjectSpaceController::uploadFile
* @see app/Http/Controllers/ProjectSpaceController.php:169
* @route '/api/projects/{project}/files'
*/
export const uploadFile = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: uploadFile.url(args, options),
    method: 'post',
})

uploadFile.definition = {
    methods: ["post"],
    url: '/api/projects/{project}/files',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\ProjectSpaceController::uploadFile
* @see app/Http/Controllers/ProjectSpaceController.php:169
* @route '/api/projects/{project}/files'
*/
uploadFile.url = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { project: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { project: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            project: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        project: typeof args.project === 'object'
        ? args.project.id
        : args.project,
    }

    return uploadFile.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\ProjectSpaceController::uploadFile
* @see app/Http/Controllers/ProjectSpaceController.php:169
* @route '/api/projects/{project}/files'
*/
uploadFile.post = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: uploadFile.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::uploadFile
* @see app/Http/Controllers/ProjectSpaceController.php:169
* @route '/api/projects/{project}/files'
*/
const uploadFileForm = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
    action: uploadFile.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::uploadFile
* @see app/Http/Controllers/ProjectSpaceController.php:169
* @route '/api/projects/{project}/files'
*/
uploadFileForm.post = (args: { project: string | number | { id: string | number } } | [project: string | number | { id: string | number } ] | string | number | { id: string | number }, options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
    action: uploadFile.url(args, options),
    method: 'post',
})

uploadFile.form = uploadFileForm

/**
* @see \App\Http\Controllers\ProjectSpaceController::deleteFile
* @see app/Http/Controllers/ProjectSpaceController.php:199
* @route '/api/projects/{project}/files/{file}'
*/
export const deleteFile = (args: { project: string | number | { id: string | number }, file: string | number | { id: string | number } } | [project: string | number | { id: string | number }, file: string | number | { id: string | number } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: deleteFile.url(args, options),
    method: 'delete',
})

deleteFile.definition = {
    methods: ["delete"],
    url: '/api/projects/{project}/files/{file}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Http\Controllers\ProjectSpaceController::deleteFile
* @see app/Http/Controllers/ProjectSpaceController.php:199
* @route '/api/projects/{project}/files/{file}'
*/
deleteFile.url = (args: { project: string | number | { id: string | number }, file: string | number | { id: string | number } } | [project: string | number | { id: string | number }, file: string | number | { id: string | number } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
            project: args[0],
            file: args[1],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        project: typeof args.project === 'object'
        ? args.project.id
        : args.project,
        file: typeof args.file === 'object'
        ? args.file.id
        : args.file,
    }

    return deleteFile.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{file}', parsedArgs.file.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\ProjectSpaceController::deleteFile
* @see app/Http/Controllers/ProjectSpaceController.php:199
* @route '/api/projects/{project}/files/{file}'
*/
deleteFile.delete = (args: { project: string | number | { id: string | number }, file: string | number | { id: string | number } } | [project: string | number | { id: string | number }, file: string | number | { id: string | number } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: deleteFile.url(args, options),
    method: 'delete',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::deleteFile
* @see app/Http/Controllers/ProjectSpaceController.php:199
* @route '/api/projects/{project}/files/{file}'
*/
const deleteFileForm = (args: { project: string | number | { id: string | number }, file: string | number | { id: string | number } } | [project: string | number | { id: string | number }, file: string | number | { id: string | number } ], options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
    action: deleteFile.url(args, {
        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
            _method: 'DELETE',
            ...(options?.query ?? options?.mergeQuery ?? {}),
        }
    }),
    method: 'post',
})

/**
* @see \App\Http\Controllers\ProjectSpaceController::deleteFile
* @see app/Http/Controllers/ProjectSpaceController.php:199
* @route '/api/projects/{project}/files/{file}'
*/
deleteFileForm.delete = (args: { project: string | number | { id: string | number }, file: string | number | { id: string | number } } | [project: string | number | { id: string | number }, file: string | number | { id: string | number } ], options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
    action: deleteFile.url(args, {
        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
            _method: 'DELETE',
            ...(options?.query ?? options?.mergeQuery ?? {}),
        }
    }),
    method: 'post',
})

deleteFile.form = deleteFileForm

const ProjectSpaceController = { page, show, uploadFile, deleteFile }

export default ProjectSpaceController